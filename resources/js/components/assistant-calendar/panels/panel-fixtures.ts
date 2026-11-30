import type {
    CalendarAppointmentDetail,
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
        record_version: 1,
        record: {
            complaint: 'Gigi ngilu',
            findings: null,
            diagnosis: null,
            treatment: null,
            medication: null,
            summary: null,
            recommendation: null,
        },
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
        latest_change_request: null,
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
        },
        wizard: wizardFixture(),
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
        doctor_id: 2,
        doctor_name: 'drg. Rina',
        branch_id: 1,
        branch_name: 'Cabang Utama',
        branch_timezone: 'Asia/Jakarta',
        local_date: '2026-11-30',
        starts_at: '2026-11-30T01:00:00.000000Z',
        ends_at: '2026-11-30T05:00:00.000000Z',
        start_minute: 480,
        end_minute: 720,
        continues_before: false,
        continues_after: false,
        state: 'open',
        state_label: 'Dibuka',
        is_running: true,
        is_finished: false,
        capacity: 10,
        filled_capacity: 4,
        remaining_capacity: 6,
        walk_in: { available: true, reason: null },
        appointments: [],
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
