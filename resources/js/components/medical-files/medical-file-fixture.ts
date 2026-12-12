import type {
    StaffMedicalFile,
    StaffPatientMedicalFile,
} from '@/components/medical-files/medical-file';

/** Data contoh fiktif item `files` (domains/06-clinical-records/backend.md §5, D-186) untuk Vitest. */
export function staffMedicalFile(
    overrides: Partial<StaffMedicalFile> = {},
): StaffMedicalFile {
    return {
        id: 7,
        name: 'Rontgen panoramik',
        size: 1_258_291,
        mime_type: 'application/pdf',
        created_at: '2036-11-12T03:15:00.000000Z',
        uploaded_by_name: 'drg. Rina',
        visible_to_patient: false,
        download_url: '/files/7/download',
        ...overrides,
    };
}

export function staffPatientMedicalFile(
    overrides: Partial<StaffPatientMedicalFile> = {},
): StaffPatientMedicalFile {
    return {
        ...staffMedicalFile(),
        visit_id: 5,
        visit_started_at: '2036-11-10T03:00:00.000000Z',
        doctor_name: 'drg. Rina',
        ...overrides,
    };
}
