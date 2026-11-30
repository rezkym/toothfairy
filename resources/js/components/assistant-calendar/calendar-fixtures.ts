import type {
    AssistantCalendar,
    CalendarAppointment,
    CalendarColumn,
    CalendarException,
    CalendarSession,
} from '@/types/assistant-calendar';

/** Data uji kalender asisten (hanya dipakai test; bentuk mengikuti `types/assistant-calendar.ts`). */
export function makeAppointment(
    overrides: Partial<CalendarAppointment> = {},
): CalendarAppointment {
    return {
        id: 1,
        queue_number: 1,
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
        appointments: [],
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
