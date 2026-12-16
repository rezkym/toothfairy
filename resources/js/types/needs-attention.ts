/** Satu baris kartu "perlu ditangani" jenis 1: sesi berpasien yang terdampak perubahan jadwal (domains/04-booking/ui.md §2.7, PK-26). */
export type NeedsAttentionSessionRow = {
    session_id: number;
    doctor_id: number;
    branch_id: number;
    /** Tanggal sesi menurut zona cabang, `Y-m-d`. */
    date: string;
    date_label: string;
    time_label: string;
    doctor_name: string;
    branch_name: string;
    /** Hanya pendaftaran pemakai kuota. */
    appointment_count: number;
    reason: string;
    reason_label: string;
};

/** Prop `needsAttention`: satu kunci per jenis (kini `sessions`); kunci tidak ada bila pengguna tanpa izin `schedules.manage`. */
export type NeedsAttention = {
    sessions: { rows: NeedsAttentionSessionRow[]; total: number };
};
