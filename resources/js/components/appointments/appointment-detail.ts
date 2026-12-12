/**
 * Whitelist `appointment` halaman `patient/appointments/show` (domains/04-booking/backend.md §5, D-138, DL-32); waktu ISO-8601 UTC,
 * ditampilkan di zona cabang. Boolean tombol (`can_*`, `cancellation_cutoff_passed`) dipakai MT-T4.6-02/MT-T4.7-02.
 */
export type PatientAppointmentDetail = {
    id: number;
    reference_number: string;
    patient_name: string;
    doctor_name: string;
    branch_name: string;
    branch_timezone: string;
    starts_at: string;
    ends_at: string;
    status: string;
    status_label: string;
    queue_number: number | null;
    rejection_reason: string | null;
    cancellation_reason: string | null;
    can_cancel: boolean;
    can_reschedule: boolean;
    cancellation_cutoff_passed: boolean;
    has_pending_reschedule: boolean;
};

/** Whitelist `events[]` (D-138): hanya perubahan status, tanpa aktor. */
export type PatientAppointmentEvent = {
    id: number;
    to_status: string;
    to_status_label: string;
    reason: string | null;
    occurred_at: string;
};
