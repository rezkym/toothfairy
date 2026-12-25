import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import type { Approval } from '@/components/appointments/approval-options';
import { ApprovalTableHarness } from '@/test-support/appointments/approval-table-harness';

// OQ-38, D-246 butir 1: baris persetujuan menampilkan catatan TEKS (+ ikon pendukung) bila pendaftaran asal permintaan
// ubah jadwal sudah Dibatalkan/Tidak Hadir; tidak tampil bila `original_ended` null. Status = teks, bukan warna saja (design/04-components/02-cards-alerts-badges.md §7).
vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn() },
    usePage: () => ({ url: '/staff/approvals' }),
}));

afterEach(() => cleanup());

function approval(overrides: Partial<Approval> = {}): Approval {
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

function renderTable(row: Approval) {
    render(
        <ApprovalTableHarness
            testId="approval-table"
            approvals={[row]}
            processingId={null}
            onOpen={() => {}}
            onApprove={() => {}}
        />,
    );
}

describe('ApprovalTable catatan pendaftaran asal selesai (D-246)', () => {
    it('original_ended ada → catatan teks tampil di baris; tombol Setujui tetap ada', () => {
        renderTable(
            approval({
                original_ended: {
                    status: 'cancelled',
                    label: 'Dibatalkan',
                    note: 'Pendaftaran asal sudah Dibatalkan.',
                },
            }),
        );

        const note = document.querySelector(
            '[data-test="approval-original-ended-5"]',
        );

        expect(note?.textContent).toBe('Pendaftaran asal sudah Dibatalkan.');
        expect(
            screen.getByRole('button', {
                name: 'Setujui pendaftaran Siti Aminah',
            }),
        ).not.toBeNull();
    });

    it('Tidak Hadir → teks dari server apa adanya', () => {
        renderTable(
            approval({
                original_ended: {
                    status: 'no_show',
                    label: 'Tidak Hadir',
                    note: 'Pasien tidak hadir di pendaftaran asal.',
                },
            }),
        );

        expect(
            document.querySelector('[data-test="approval-original-ended-5"]')
                ?.textContent,
        ).toBe('Pasien tidak hadir di pendaftaran asal.');
    });

    it('original_ended null → tanpa catatan', () => {
        renderTable(approval());

        expect(
            document.querySelector('[data-test="approval-original-ended-5"]'),
        ).toBeNull();
    });
});
