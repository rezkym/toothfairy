import type { StaffAppointmentDetail } from '@/components/appointments/staff-appointment-detail';

/** Pendaftaran petugas contoh untuk test komponen (`StaffAppointmentDetail`, D-141). */
export function staffAppointment(
    overrides: Partial<StaffAppointmentDetail> = {},
): StaffAppointmentDetail {
    return {
        id: 7,
        reference_number: 'BK-20261110-0001',
        source: 'offline',
        source_label: 'Offline',
        status: 'registered',
        status_label: 'Terdaftar',
        queue_number: 7,
        rejection_reason: null,
        cancellation_reason: null,
        patient_name: 'Dodi Pemilik',
        medical_record_number: 'RM-2026-00012',
        doctor_name: 'drg. Rina Wijaya',
        branch_name: 'Cabang Utama',
        branch_timezone: 'Asia/Jakarta',
        starts_at: '2026-11-10T01:00:00.000000Z',
        ends_at: '2026-11-10T05:00:00.000000Z',
        can_cancel: true,
        can_reschedule: true,
        has_pending_reschedule: false,
        visit_url: null,
        patient_url: null,
        ...overrides,
    };
}
