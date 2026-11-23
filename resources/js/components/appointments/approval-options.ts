import { DEFAULT_QUERY_KEYS } from '@/components/data-table/data-table-query';
import type { ActiveSort } from '@/components/data-table/data-table-query';
import { index } from '@/routes/staff/approvals';

/** Riwayat `approvals.data[].events[]` (03-system-design §2.2, D-121); waktu ISO-8601 UTC. */
export type ApprovalEvent = {
    id: number;
    event_type: string;
    event_type_label: string;
    from_status: string | null;
    from_status_label: string | null;
    to_status: string | null;
    to_status_label: string | null;
    from_sort_order: number | null;
    to_sort_order: number | null;
    reason: string | null;
    occurred_at: string;
};

/** Sesi pendaftaran (D-121); diformat di `branch_timezone`. */
export type ApprovalSession = {
    id: number;
    doctor_id: number;
    doctor_name: string;
    branch_id: number;
    branch_name: string;
    branch_timezone: string;
    starts_at: string;
    ends_at: string;
    state: string;
    state_label: string;
    capacity: number;
    filled_capacity: number;
    remaining_capacity: number;
    is_running: boolean;
    is_finished: boolean;
};

/** Catatan pendaftaran asal yang sudah berakhir; `note` dari server apa adanya. */
export type ApprovalOriginEnded = {
    status: string;
    label: string;
    note: string;
};

/** Whitelist `approvals.data[]` (03-system-design §2.2, D-121). */
export type Approval = {
    id: number;
    reference_number: string;
    source: string;
    source_label: string;
    status: string;
    status_label: string;
    created_at: string;
    is_priority: boolean;
    patient: { id: number; name: string; medical_record_number: string };
    session: ApprovalSession;
    events: ApprovalEvent[];
    /** OQ-38, D-246: catatan bila pendaftaran asal permintaan ubah jadwal sudah Dibatalkan/Tidak Hadir; selain itu null. */
    original_ended: ApprovalOriginEnded | null;
};

export type ApprovalFilters = {
    doctor_id: number | null;
    branch_id: number | null;
    date: string | null;
    q: string | null;
};

/** Total di atas tabel (design/04 §7.1, D-122 butir 4). */
export function approvalsCountText(total: number): string {
    return `${total} pendaftaran`;
}

/** Filter selain `q`: hanya yang terisi (D-121, D-122 butir 3). */
export function approvalFilterParams(
    filters: ApprovalFilters,
): Record<string, string | number> {
    return {
        ...(filters.doctor_id !== null && { doctor_id: filters.doctor_id }),
        ...(filters.branch_id !== null && { branch_id: filters.branch_id }),
        ...(filters.date !== null && { date: filters.date }),
    };
}

/**
 * URL daftar persetujuan: filter yang terisi, kata kunci aktif (D-121, D-122 butir 3, D-255), dan urutan pilihan pengguna
 * bila ada (D-265). Tanpa `page`: mengganti filter kembali ke halaman pertama.
 */
export function approvalsUrl(
    filters: ApprovalFilters,
    sort: ActiveSort | null = null,
): string {
    return index({
        query: {
            ...approvalFilterParams(filters),
            ...(filters.q !== null && { q: filters.q }),
            ...(sort !== null && {
                [DEFAULT_QUERY_KEYS.sort]: sort.column,
                [DEFAULT_QUERY_KEYS.direction]: sort.direction,
            }),
        },
    }).url;
}

/** Setujui hanya untuk sesi Open yang belum selesai (D-120); selain itu tombol nonaktif (D-122 butir 8). */
export function canApprove(
    session: Pick<ApprovalSession, 'state' | 'is_finished'>,
): boolean {
    return session.state === 'open' && !session.is_finished;
}

/** Grup "Sesi hari ini/berjalan" di atas per halaman, urutan server dipertahankan (BOOK-17, D-121). */
export function splitByPriority<T extends { is_priority: boolean }>(
    rows: T[],
): { priority: T[]; others: T[] } {
    return {
        priority: rows.filter((row) => row.is_priority),
        others: rows.filter((row) => !row.is_priority),
    };
}

/** Kalimat alert warning grup prioritas (D-122 butir 6). */
export function priorityAlertText(count: number): string {
    return `${count} pendaftaran menunggu untuk sesi hari ini atau yang sedang berjalan. Setujui atau tolak sebelum sesi berakhir.`;
}

/** Baris 2 kolom Sesi: "{dokter} · {cabang}" (D-122 butir 5). */
export function sessionPracticeText(
    session: Pick<ApprovalSession, 'doctor_name' | 'branch_name'>,
): string {
    return `${session.doctor_name} · ${session.branch_name}`;
}

/** Perubahan status di riwayat "{dari} → {ke}"; null bila event tidak mengubah status (D-122 butir 7). */
export function eventStatusText(
    event: Pick<ApprovalEvent, 'from_status_label' | 'to_status_label'>,
): string | null {
    if (event.from_status_label === null && event.to_status_label === null) {
        return null;
    }

    return `${event.from_status_label ?? '—'} → ${event.to_status_label ?? '—'}`;
}
