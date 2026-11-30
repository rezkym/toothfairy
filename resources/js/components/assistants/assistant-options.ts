/** Bentuk StaffAssistantResource (03-system-design §2.2, D-83). */
export type Assistant = {
    id: number;
    name: string;
    branch_id: number;
    branch_name: string;
    branch_timezone: string;
    status: 'pending_configuration' | 'active' | 'revoked';
    status_label: string;
    created_at: string | null;
};

/** Bentuk AssistantInviteResource (03-system-design §2.2, D-83). */
export type Invite = {
    id: number;
    masked_code: string;
    branch_id: number;
    branch_name: string;
    branch_timezone: string;
    status: 'pending' | 'accepted' | 'expired' | 'revoked';
    status_label: string;
    expires_at: string;
    can_revoke: boolean;
};

type Tone = 'success' | 'warning' | 'neutral';

// Nada badge design/04 §5.2; teks label selalu dari server.
export const ASSIGNMENT_TONE: Record<Assistant['status'], Tone> = {
    pending_configuration: 'warning',
    active: 'success',
    revoked: 'neutral',
};
export const INVITE_TONE: Record<Invite['status'], Tone> = {
    pending: 'warning',
    accepted: 'success',
    expired: 'neutral',
    revoked: 'neutral',
};

/** Kunci query dua daftar halaman `staff/assistants` (D-265); sama dengan nama paginator dan `AssistantInviteIndexRequest`. */
export const ASSISTANT_KEYS = {
    page: 'assistants_page',
    sort: 'assistants_sort',
    direction: 'assistants_direction',
    perPage: 'assistants_per_page',
};
export const INVITE_KEYS = {
    page: 'invites_page',
    sort: 'invites_sort',
    direction: 'invites_direction',
    perPage: 'invites_per_page',
};
