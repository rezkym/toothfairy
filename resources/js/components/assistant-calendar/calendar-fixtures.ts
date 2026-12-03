import type {
    AssistantCalendar,
    CalendarAppointment,
    CalendarColumn,
    CalendarException,
    CalendarPendingAppointment,
    CalendarSession,
} from '@/types/assistant-calendar';

/**
 * Data uji kalender asisten (hanya dipakai test; bentuk mengikuti `types/assistant-calendar.ts`). Field v2 (D-313..D-317)
 * ditulis sesuai kontrak `03` §2.2 karena server B2 belum ada: bawaan kotak Terdaftar = boleh diurutkan dan dipindah.
 */
export function makeAppointment(
    overrides: Partial<CalendarAppointment> = {},
): CalendarAppointment {
    return {
        id: 1,
        is_pending: false,
        queue_number: 1,
        sort_order: overrides.sort_order ?? overrides.queue_number ?? 1,
        can_reorder: true,
        can_reschedule: true,
        can_drag: true,
        patient_name: 'Budi Santoso',
        medical_record_number: 'RM-0001',
        status: 'registered',
        status_label: 'Terdaftar',
        source: 'online',
        source_label: 'Online',
        source_short_label: 'Online',
        ...overrides,
    };
}

export function makeSession(
    overrides: Partial<CalendarSession> = {},
): CalendarSession {
    return {
        id: 10,
        doctor_id: 7,
        doctor_name: 'drg. Rina',
        branch_id: 1,
        branch_name: 'Cabang Pusat',
        branch_timezone: 'Asia/Jakarta',
        local_date: '2026-11-30',
        starts_at: '2026-11-30T02:00:00.000000Z',
        ends_at: '2026-11-30T05:00:00.000000Z',
        start_minute: 540,
        end_minute: 720,
        continues_before: false,
        continues_after: false,
        state: 'open',
        state_label: 'Dibuka',
        is_running: false,
        is_finished: false,
        capacity: 5,
        filled_capacity: 3,
        remaining_capacity: 2,
        walk_in: { available: true, reason: null },
        move_target: { available: true, reason: null },
        can_reorder: true,
        appointments: [],
        pending_appointments: [],
        ...overrides,
    };
}

export function makePendingAppointment(
    overrides: Partial<CalendarPendingAppointment> = {},
): CalendarPendingAppointment {
    return {
        id: 50,
        is_pending: true,
        queue_number: null,
        patient_name: 'Siti Aminah',
        medical_record_number: 'RM-0050',
        status: 'pending_approval',
        status_label: 'Menunggu Persetujuan',
        source: 'online',
        source_label: 'Online',
        source_short_label: 'Online',
        submitted_at: '2026-11-29T03:00:00.000000Z',
        can_approve: true,
        can_reject: true,
        can_drag: false,
        is_reschedule_request: false,
        ...overrides,
    };
}

export function makeException(
    overrides: Partial<CalendarException> = {},
): CalendarException {
    return {
        date: '2026-11-30',
        doctor_id: 7,
        branch_id: 2,
        branch_name: 'Cabang Barat',
        reason: 'Cuti tahunan',
        start_minute: 0,
        end_minute: 1440,
        ...overrides,
    };
}

export function makeColumn(
    overrides: Partial<CalendarColumn> = {},
): CalendarColumn {
    return {
        key: 'doctor-7',
        date: '2026-11-30',
        doctor: { id: 7, display_name: 'drg. Rina' },
        patient_count: 0,
        sessions: [],
        exceptions: [],
        ...overrides,
    };
}

export function makeCalendar(
    overrides: Partial<AssistantCalendar> = {},
): AssistantCalendar {
    return {
        timezone: 'Asia/Jakarta',
        today: '2026-11-30',
        axis: { start_hour: 8, end_hour: 17 },
        appointment_count: 0,
        columns: [makeColumn()],
        ...overrides,
    };
}
