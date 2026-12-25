import type { ChangeRequest } from '@/components/change-requests/change-request-options';

/** Data contoh fiktif item `changeRequests.data` (StaffMedicalChangeRequestResource, domains/06-clinical-records/backend.md §5.2, D-176). */
export function changeRequest(
    overrides: Partial<ChangeRequest> = {},
): ChangeRequest {
    return {
        id: 9,
        visit_id: 12,
        patient_name: 'Siti Aminah',
        medical_record_number: 'RM-2036-00001',
        doctor_name: 'drg. Rina',
        branch_name: 'Cabang Makassar',
        branch_timezone: 'Asia/Makassar',
        requested_by_name: 'Sari Asisten',
        created_at: '2036-11-10T03:00:00.000000Z',
        status: 'pending',
        status_label: 'Menunggu',
        reason: 'Pasien menyebut keluhan tambahan.',
        review_note: null,
        reviewed_at: null,
        fields: [
            { value: 'complaint', label: 'Keluhan' },
            { value: 'internal_note', label: 'Catatan internal' },
        ],
        before_values: { complaint: 'Gigi nyeri', internal_note: null },
        proposed_values: {
            complaint: 'Gigi nyeri saat minum dingin',
            internal_note: 'Pasien cemas',
        },
        odontogram: null,
        treatment_choices: null,
        can: { approve: true, reject: true },
        ...overrides,
    };
}
