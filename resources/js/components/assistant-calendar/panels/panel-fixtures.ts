import type {
    CalendarAppointment,
    CalendarAppointmentDetail,
    CalendarPendingAppointment,
    CalendarSession,
    CalendarVisitHistory,
    CalendarWizard,
} from '@/types/assistant-calendar';

/** Fixture test panel: bentuk persis kontrak `03` §2.2 (JSON detail, riwayat, sesi kalender). */
export function wizardFixture(
    overrides: Partial<CalendarWizard> = {},
): CalendarWizard {
    return {
        active: true,
        reason: null,
        mode: 'direct',
        direct_fields: [
            'complaint',
            'findings',
            'diagnosis',
            'treatment',
            'medication',
            'summary',
            'recommendation',
        ],
        request_fields: [],
        can_manage_visibility: true,
        can_manage_files: true,
        has_record: true,
        has_content: false,
        record: {
            complaint: 'Gigi ngilu',
            findings: null,
            diagnosis: null,
            treatment: null,
            medication: null,
            summary: null,
            recommendation: null,
            treatment_choices: [],
        },
        treatment_options: [
            { id: 4, name: 'Scaling' },
            { id: 7, name: 'Tambal gigi' },
        ],
        fields: [
            { key: 'complaint', label: 'Keluhan', is_visible_to_patient: true },
            {
                key: 'findings',
                label: 'Hasil pemeriksaan',
                is_visible_to_patient: false,
            },
            {
                key: 'diagnosis',
                label: 'Diagnosis',
                is_visible_to_patient: true,
            },
            {
                key: 'treatment',
                label: 'Tindakan',
                is_visible_to_patient: true,
            },
            {
                key: 'medication',
                label: 'Obat/resep',
                is_visible_to_patient: true,
            },
            {
                key: 'summary',
                label: 'Ringkasan pemeriksaan',
                is_visible_to_patient: true,
            },
            {
                key: 'recommendation',
                label: 'Rekomendasi perawatan',
                is_visible_to_patient: true,
            },
        ],
        record_version: 1,
        files: [],
        ...overrides,
    };
}

export function detailFixture(
    overrides: Partial<CalendarAppointmentDetail> = {},
): CalendarAppointmentDetail {
    return {
        id: 12,
        reference_number: 'TF-0012',
        source: 'offline',
        source_label: 'Langsung (petugas)',
        status: 'in_service',
        status_label: 'Sedang Diperiksa',
        queue_number: 3,
        rejection_reason: null,
        cancellation_reason: null,
        patient_name: 'Budi Santoso',
        medical_record_number: 'RM-000123',
        session_id: 5,
        doctor_name: 'drg. Rina',
        branch_name: 'Cabang Utama',
        branch_timezone: 'Asia/Jakarta',
        starts_at: '2026-11-30T01:00:00.000000Z',
        ends_at: '2026-11-30T05:00:00.000000Z',
        session_delay_minutes: null,
        session_past_hours_unserved_count: null,
        visit_id: 40,
        visit_url: '/staff/visits/40',
        patient_url: '/staff/patients/9',
        actions: {
            check_in: false,
            call: false,
            complete: true,
            complete_reason: null,
            mark_no_show: false,
            restore: false,
            cancel: false,
            approve: false,
            reject: false,
            reorder: false,
            reschedule: false,
        },
        wizard: wizardFixture(),
        reschedule_from: null,
        ...overrides,
    };
}

export function historyFixture(): CalendarVisitHistory {
    return {
        visits: [
            {
                id: 31,
                started_at: '2026-11-10T02:00:00.000000Z',
                doctor_name: 'drg. Rina',
                branch_name: 'Cabang Utama',
                branch_timezone: 'Asia/Jakarta',
                visit_url: '/staff/visits/31',
                record: {
                    complaint: 'Gusi bengkak',
                    findings: null,
                    diagnosis: 'Gingivitis',
                    treatment: null,
                    medication: null,
                    summary: null,
                    recommendation: null,
                    treatment_choices: [],
                },
            },
            {
                id: 22,
                started_at: '2026-10-01T02:00:00.000000Z',
                doctor_name: 'drg. Rina',
                branch_name: 'Cabang Utama',
                branch_timezone: 'Asia/Jakarta',
                visit_url: null,
                record: null,
            },
        ],
        total: 14,
    };
}

export function sessionFixture(
    overrides: Partial<CalendarSession> = {},
): CalendarSession {
    return {
        id: 5,
        doctor_name: 'drg. Rina',
        branch_name: 'Cabang Utama',
        branch_timezone: 'Asia/Jakarta',
        starts_at: '2026-11-30T01:00:00.000000Z',
        ends_at: '2026-11-30T05:00:00.000000Z',
        start_minute: 480,
        end_minute: 720,
        continues_before: false,
        continues_after: false,
        state: 'open',
        state_label: 'Dibuka',
        is_running: true,
        capacity: 10,
        filled_capacity: 4,
        remaining_capacity: 6,
        walk_in: { available: true, reason: null },
        move_target: { available: true, reason: null },
        can_reorder: true,
        delay_minutes: null,
        past_hours_unserved_count: null,
        appointments: [],
        pending_appointments: [],
        ...overrides,
    };
}

/** Respons `fetch` JSON sederhana untuk `vi.stubGlobal('fetch', …)`. */
export function jsonResponse(body: unknown, status = 200): Response {
    return new Response(JSON.stringify(body), {
        status,
        headers: { 'Content-Type': 'application/json' },
    });
}

/** Kotak berantrean sesi (kontrak v2 lengkap: `sort_order`, `can_*`). */
export function boxFixture(
    overrides: Partial<CalendarAppointment> = {},
): CalendarAppointment {
    return {
        id: 1,
        is_pending: false,
        queue_number: 1,
        sort_order: 1,
        patient_name: 'Budi Santoso',
        medical_record_number: 'RM-0001',
        status: 'registered',
        status_label: 'Terdaftar',
        source: 'online',
        source_label: 'Online',
        source_short_label: 'Online',
        can_reorder: true,
        can_reschedule: true,
        can_drag: true,
        ...overrides,
    };
}

/** Kotak menunggu persetujuan (D-315). */
export function pendingBoxFixture(
    overrides: Partial<CalendarPendingAppointment> = {},
): CalendarPendingAppointment {
    return {
        id: 50,
        is_pending: true,
        queue_number: null,
        patient_name: 'Wati Lestari',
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

/**
 * Sesi asal 09.00–12.00 WIB (id 10) berisi Budi (1, Terdaftar), Sari (2, Menunggu), Joko (3, Sedang Diperiksa, tidak
 * bisa diurutkan) dan Dewi (4, Terlambat), urut `sort_order`.
 */
export function moveSessionFixture(
    overrides: Partial<CalendarSession> = {},
): CalendarSession {
    return sessionFixture({
        id: 10,
        starts_at: '2026-11-30T02:00:00.000000Z',
        ends_at: '2026-11-30T05:00:00.000000Z',
        capacity: 6,
        filled_capacity: 4,
        remaining_capacity: 2,
        can_reorder: true,
        move_target: { available: true, reason: null },
        appointments: [
            boxFixture(),
            boxFixture({
                id: 2,
                queue_number: 2,
                sort_order: 2,
                patient_name: 'Sari Dewi',
                status: 'waiting',
                status_label: 'Menunggu',
                can_reschedule: false,
            }),
            boxFixture({
                id: 3,
                queue_number: 3,
                sort_order: 3,
                patient_name: 'Joko Susilo',
                status: 'in_service',
                status_label: 'Sedang Diperiksa',
                can_reorder: false,
                can_reschedule: false,
                can_drag: false,
            }),
            boxFixture({
                id: 4,
                queue_number: 4,
                sort_order: 4,
                patient_name: 'Dewi Anggraini',
                status: 'late',
                status_label: 'Terlambat',
            }),
        ],
        pending_appointments: [],
        ...overrides,
    });
}

/** Sesi tujuan: 13.00–15.00 WIB hari sama (id 11, sisa 3) dan 1 Des (id 12, penuh, tidak tersedia). */
export function targetSessionsFixture(): CalendarSession[] {
    return [
        sessionFixture({
            id: 11,
            doctor_name: 'drg. Sari',
            branch_name: 'Cabang Barat',
            starts_at: '2026-11-30T06:00:00.000000Z',
            ends_at: '2026-11-30T08:00:00.000000Z',
            remaining_capacity: 3,
            move_target: { available: true, reason: null },
        }),
        sessionFixture({
            id: 12,
            starts_at: '2026-12-01T02:00:00.000000Z',
            ends_at: '2026-12-01T05:00:00.000000Z',
            remaining_capacity: 0,
            move_target: { available: false, reason: 'Kuota penuh.' },
        }),
    ];
}
