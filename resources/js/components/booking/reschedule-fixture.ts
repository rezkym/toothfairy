import type { RescheduleAppointment } from '@/components/booking/reschedule-current-card';

/** Prop `rescheduleAppointment` contoh untuk test komponen (domains/04-booking/backend.md §5 D-131); sesi Sel 10 Nov 08.00 WIB. */
export function rescheduleAppointment(
    overrides: Partial<RescheduleAppointment> = {},
): RescheduleAppointment {
    return {
        id: 30,
        reference_number: 'BK-20261110-0030',
        patient_id: 7,
        patient_name: 'Siti Aminah',
        doctor_id: 3,
        doctor_name: 'drg. Rina Wijaya',
        branch_id: 2,
        branch_name: 'Cabang Utama',
        branch_timezone: 'Asia/Jakarta',
        starts_at: '2026-11-10T01:00:00.000000Z',
        ends_at: '2026-11-10T05:00:00.000000Z',
        status: 'registered',
        status_label: 'Terdaftar',
        reschedule_deadline_at: '2026-11-10T00:00:00.000000Z',
        ...overrides,
    };
}
