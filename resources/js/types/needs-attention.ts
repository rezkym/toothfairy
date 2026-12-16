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

/** Satu baris kartu "perlu ditangani" jenis 2: pasien Terdaftar, Terlambat, atau Menunggu yang tersisa setelah sesi lewat (domains/04-booking/ui.md §2.7, PK-38). */
export type NeedsAttentionAppointmentRow = {
    appointment_id: number;
    session_id: number;
    doctor_id: number;
    branch_id: number;
    patient_name: string;
    queue_number: number;
    status: string;
    status_label: string;
    /** Tanggal sesi menurut zona cabang, `Y-m-d`. */
    date: string;
    date_label: string;
    time_label: string;
    doctor_name: string;
    branch_name: string;
    /** Hak Pindah jadwal pada baris ini (hak pindah jadwal petugas pada praktik itu, tanpa pengganti menunggu persetujuan). */
    can_reschedule: boolean;
};

/**
 * Prop `needsAttention`: satu kunci per jenis. `sessions` (jenis 1) hanya ada bagi pemegang izin `schedules.manage`; `appointments` (jenis 2)
 * hanya ada bagi pemegang izin `queue.manage`. `no_show_notice` = kalimat akibat dialog Tandai Tidak Hadir untuk pasien tersisa (satu sumber: server).
 */
export type NeedsAttention = {
    sessions?: { rows: NeedsAttentionSessionRow[]; total: number };
    appointments?: {
        rows: NeedsAttentionAppointmentRow[];
        total: number;
        no_show_notice: string;
    };
};
