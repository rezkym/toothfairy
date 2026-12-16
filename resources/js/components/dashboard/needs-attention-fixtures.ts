import type {
    NeedsAttention,
    NeedsAttentionAppointmentRow,
    NeedsAttentionSessionRow,
} from '@/types/needs-attention';

/** Kalimat server untuk dialog Tandai Tidak Hadir pasien tersisa (`lang/id/queue.php` `no_show_remaining_notice`). */
export const NO_SHOW_REMAINING_NOTICE =
    'Sesi ini sudah lewat, jadi pasien tidak dapat dipulihkan ke antrean setelah ditandai tidak hadir.';

/** Data contoh tetap untuk test kartu, tombol toolbar, dan panel "perlu ditangani" (nama karangan; baris jenis sesi tanpa nama pasien, baris jenis pasien tersisa dengan nama karangan). */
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

/** Satu baris jenis 2 (nama karangan; status Terdaftar bila tidak diubah). */
export function remainingRow(
    id: number,
    overrides: Partial<NeedsAttentionAppointmentRow> = {},
): NeedsAttentionAppointmentRow {
    return {
        appointment_id: id,
        session_id: 20 + id,
        doctor_id: 7,
        branch_id: 3,
        patient_name: `Pasien Contoh ${id}`,
        queue_number: id,
        status: 'registered',
        status_label: 'Terdaftar',
        date: '2036-11-12',
        date_label: 'Rabu, 12 November 2036',
        time_label: '09.00–10.00 WIB',
        doctor_name: 'drg. Sari',
        branch_name: 'Padang',
        can_reschedule: true,
        ...overrides,
    };
}

/** Prop hanya jenis 2 (tanpa kunci `sessions`, seperti pengguna tanpa izin `schedules.manage`). */
export function needsAttentionAppointments(
    rows: number,
    total = rows,
): NeedsAttention {
    return {
        appointments: {
            rows: Array.from({ length: rows }, (_, index) =>
                remainingRow(index + 1),
            ),
            total,
            no_show_notice: NO_SHOW_REMAINING_NOTICE,
        },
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
