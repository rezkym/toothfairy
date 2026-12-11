/** Bentuk StaffAssistantResource (domains/02-access-organization/backend.md §5, D-83). */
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

/** Bentuk AssistantInviteResource (domains/02-access-organization/backend.md §5, D-83). */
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

// Nada badge design/04-components/02-cards-alerts-badges.md §8.2; teks label selalu dari server.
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

/**
 * Daftar yang tampil di ponsel (<768px, D-330): satu daftar sekali waktu lewat segmen. Disimpan di URL sebagai `?tab=undangan`;
 * Asisten (bawaan) tanpa kunci, nilai tak dikenal dibaca Asisten. Mulai 768px kedua daftar tampil berdampingan.
 */
export const VIEW_KEY = 'tab';
export type AssistantsView = 'asisten' | 'undangan';
