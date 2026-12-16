/**
 * Whitelist `appointment` halaman `staff/appointments/show` (domains/04-booking/backend.md §5, D-141, DL-32); waktu ISO-8601 UTC,
 * ditampilkan di zona cabang. `can_cancel` mengikuti transisi sah ke Cancelled (tanpa batas waktu bagi petugas);
 * `can_reschedule` dan `has_pending_reschedule` dipakai MT-T4.7-02 / alert ubah jadwal ditahan.
 */
export type StaffAppointmentDetail = {
    id: number;
    reference_number: string;
    source: string;
    source_label: string;
    status: string;
    status_label: string;
    queue_number: number | null;
    rejection_reason: string | null;
    cancellation_reason: string | null;
    patient_name: string;
    medical_record_number: string;
    doctor_name: string;
    branch_name: string;
    branch_timezone: string;
    starts_at: string;
    ends_at: string;
    can_cancel: boolean;
    can_reschedule: boolean;
    /** Hanya ada untuk pasien tersisa setelah sesi lewat (D-699): hak Tandai Tidak Hadir menurut Policy. */
    can_mark_no_show?: boolean;
    /** Hanya ada untuk pasien tersisa setelah sesi lewat: kalimat akibat dialog Tandai Tidak Hadir dari server. */
    no_show_notice?: string;
    has_pending_reschedule: boolean;
    /** URL relatif halaman kunjungan; null bila belum ada kunjungan atau tanpa hak (OQ-25, D-241 butir 2). */
    visit_url: string | null;
    /** URL relatif halaman pasien; null bila tanpa hak (OQ-25). */
    patient_url: string | null;
};

/** Whitelist `events[]` petugas (D-141): hanya perubahan status, tanpa aktor; bentuknya sama dengan sisi pasien. */
export type StaffAppointmentEvent = {
    id: number;
    to_status: string;
    to_status_label: string;
    reason: string | null;
    occurred_at: string;
};
