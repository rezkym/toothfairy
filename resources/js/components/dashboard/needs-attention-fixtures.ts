import type {
    NeedsAttention,
    NeedsAttentionSessionRow,
} from '@/types/needs-attention';

/** Data contoh tetap untuk test kartu, tombol toolbar, dan panel "perlu ditangani" (nama karangan; tanpa nama pasien). */
export function needsAttentionRow(
    id: number,
    overrides: Partial<NeedsAttentionSessionRow> = {},
): NeedsAttentionSessionRow {
    return {
        session_id: id,
        doctor_id: 7,
        branch_id: 3,
        date: '2036-11-12',
        date_label: 'Rabu, 12 November 2036',
        time_label: '09.00–10.00 WIB',
        doctor_name: 'drg. Sari',
        branch_name: 'Padang',
        appointment_count: 2,
        reason: 'pattern_changed',
        reason_label: 'Jadwal rutin diubah',
        ...overrides,
    };
}

export function needsAttention(rows: number, total = rows): NeedsAttention {
    return {
        sessions: {
            rows: Array.from({ length: rows }, (_, index) =>
                needsAttentionRow(index + 1),
            ),
            total,
        },
    };
}
