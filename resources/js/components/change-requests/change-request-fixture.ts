import type {
    ChangeRequest,
    ChangeRequestPaginator,
} from '@/components/change-requests/change-request-options';

/** Data contoh fiktif item `changeRequests.data` (StaffMedicalChangeRequestResource, 03-system-design §2.2, D-176). */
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
        can: { approve: true, reject: true },
        ...overrides,
    };
}

/** Paginator Resource `{data, links, meta}` satu halaman (D-176). */
export function changeRequestPage(
    data: ChangeRequest[],
    overrides: Partial<ChangeRequestPaginator['meta']> = {},
    links: Partial<ChangeRequestPaginator['links']> = {},
): ChangeRequestPaginator {
    return {
        data,
        links: {
            first: '/staff/change-requests?page=1',
            last: '/staff/change-requests?page=1',
            prev: null,
            next: null,
            ...links,
        },
        meta: {
            current_page: 1,
            from: data.length > 0 ? 1 : null,
            last_page: 1,
            links: [],
            path: '/staff/change-requests',
            per_page: 20,
            to: data.length > 0 ? data.length : null,
            total: data.length,
            ...overrides,
        },
    };
}
