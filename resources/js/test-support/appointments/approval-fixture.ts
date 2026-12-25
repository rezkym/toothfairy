import type { Approval } from '@/components/appointments/approval-options';

/** Baris `approvals.data[]` untuk test; `overrides` menimpa field tingkat atas. */
export function approvalFixture(overrides: Partial<Approval> = {}): Approval {
    return {
        id: 5,
        reference_number: 'BK-20361110-0005',
        source: 'online',
        source_label: 'Online',
        status: 'pending_approval',
        status_label: 'Menunggu Persetujuan',
        created_at: '2036-11-01T02:15:00.000000Z',
        is_priority: false,
        patient: {
            id: 1,
            name: 'Siti Aminah',
            medical_record_number: 'RM-2036-00001',
        },
        session: {
            id: 2,
            doctor_id: 1,
            doctor_name: 'drg. Heidi Mariska',
            branch_id: 1,
            branch_name: 'Cabang Cempaka',
            branch_timezone: 'Asia/Jakarta',
            starts_at: '2036-11-10T01:00:00.000000Z',
            ends_at: '2036-11-10T01:30:00.000000Z',
            state: 'open',
            state_label: 'Dibuka',
            capacity: 5,
            filled_capacity: 1,
            remaining_capacity: 4,
            is_running: false,
            is_finished: false,
        },
        events: [],
        original_ended: null,
        ...overrides,
    };
}
