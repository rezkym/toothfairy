import type {
    NeedsAttention,
    NeedsAttentionAppointmentRow,
    NeedsAttentionSessionRow,
} from '@/types/needs-attention';

/** Teks petugas kartu "perlu ditangani" (domains/04-booking/ui.md §2.7, design/05-ux-writing.md; PK-26, D-529, PK-38, D-698). */
export const needsAttentionText = {
    title: 'Perlu ditangani',
    sessionsSubtitle: 'Sesi berpasien terdampak perubahan jadwal',
    appointmentsSubtitle: 'Pasien yang tersisa setelah sesi lewat',
    reschedule: 'Pindah jadwal',
    markNoShow: 'Tandai Tidak Hadir',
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

/** Jumlah seluruh hal yang perlu ditangani (kedua jenis), untuk tombol toolbar kalender dan keputusan kartu tampil. */
export function attentionTotal(
    needsAttention: NeedsAttention | undefined,
): number {
    return (
        (needsAttention?.sessions?.total ?? 0) +
        (needsAttention?.appointments?.total ?? 0)
    );
}

/** Nomor antrean pada baris jenis 2. */
export function queueNumberText(queueNumber: number): string {
    return `No. ${queueNumber}`;
}

/** Baris kedua jenis 2: tanggal · jam · dokter · cabang. */
export function appointmentRowMeta(row: NeedsAttentionAppointmentRow): string {
    return [
        row.date_label,
        row.time_label,
        row.doctor_name,
        row.branch_name,
    ].join(' · ');
}
