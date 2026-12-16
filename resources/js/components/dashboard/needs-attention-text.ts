import type { NeedsAttentionSessionRow } from '@/types/needs-attention';

/** Teks petugas kartu "perlu ditangani" (domains/04-booking/ui.md §2.7, design/05-ux-writing.md; PK-26, D-529). */
export const needsAttentionText = {
    title: 'Perlu ditangani',
    sessionsSubtitle: 'Sesi berpasien terdampak perubahan jadwal',
    viewSession: 'Lihat sesi',
    openDate: 'Buka tanggal',
    empty: 'Tidak ada lagi yang perlu ditangani.',
} as const;

export function appointmentCountText(count: number): string {
    return `${count} pendaftaran`;
}

/** Satu kalimat per baris, tanpa nama pasien. */
export function sessionRowSentence(row: NeedsAttentionSessionRow): string {
    return [
        row.date_label,
        row.time_label,
        row.doctor_name,
        row.branch_name,
        appointmentCountText(row.appointment_count),
        row.reason_label,
    ].join(' · ');
}

export function remainingText(remaining: number): string {
    return `${remaining} lainnya tampil setelah baris di atas ditangani.`;
}
