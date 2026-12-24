import type {
    PatientFollowUp,
    StaffFollowUp,
    StaffPatientFollowUp,
} from '@/components/follow-ups/follow-up';

/** Data contoh fiktif item kontrol pasien (domains/06-clinical-records/backend.md §5.2 (kontrol pasien), D-189) untuk Vitest. */
export function patientFollowUp(
    overrides: Partial<PatientFollowUp> = {},
): PatientFollowUp {
    return {
        id: 3,
        patient_name: 'Siti Aminah',
        doctor_name: 'drg. Rina',
        branch_name: 'Cabang Utama',
        branch_timezone: 'Asia/Jakarta',
        due_on: '2036-11-18',
        note: 'Kontrol tambalan gigi geraham kiri.',
        status: 'scheduled',
        status_label: 'Terjadwal',
        ...overrides,
    };
}

/** Item `follow_ups` `staff/visits/show` (D-189). */
export function staffFollowUp(
    overrides: Partial<StaffFollowUp> = {},
): StaffFollowUp {
    return {
        id: 4,
        due_on: '2036-11-18',
        note: 'Kontrol tambalan gigi geraham kiri.',
        status: 'scheduled',
        status_label: 'Terjadwal',
        can_update: true,
        version: 1,
        ...overrides,
    };
}

/** Item `follow_ups` `staff/patients/show` (D-189). */
export function staffPatientFollowUp(
    overrides: Partial<StaffPatientFollowUp> = {},
): StaffPatientFollowUp {
    return {
        ...staffFollowUp(),
        visit_id: 12,
        visit_started_at: '2036-11-10T03:00:00.000000Z',
        doctor_name: 'drg. Rina',
        ...overrides,
    };
}
