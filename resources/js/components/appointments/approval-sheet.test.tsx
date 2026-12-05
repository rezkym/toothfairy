import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, beforeAll, describe, expect, it, vi } from 'vite-plus/test';

import type { Approval } from '@/components/appointments/approval-options';
import { ApprovalSheet } from '@/components/appointments/approval-sheet';

// OQ-38, D-246 butir 1: sheet detail memuat catatan (alert warning, teks) bila `original_ended`; tidak ada bila null.
vi.mock('@inertiajs/react', () => ({
    Link: ({
        href,
        children,
        ...props
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
}));

beforeAll(() => {
    window.matchMedia ??= ((query: string) => ({
        matches: false,
        media: query,
        addEventListener: () => {},
        removeEventListener: () => {},
        addListener: () => {},
        removeListener: () => {},
        dispatchEvent: () => false,
        onchange: null,
    })) as unknown as typeof window.matchMedia;
});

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

function renderSheet(row: Approval) {
    render(
        <ApprovalSheet
            approval={row}
            open
            error={null}
            processing={false}
            onOpenChange={() => {}}
            onCloseAutoFocus={() => {}}
            onApprove={() => {}}
            onReject={() => {}}
        />,
    );
}

describe('ApprovalSheet catatan pendaftaran asal selesai (D-246)', () => {
    it('original_ended ada → alert catatan teks, tanpa role alert (bukan pesan dinamis); Setujui dan Tolak tetap ada', () => {
        renderSheet(
            approval({
                original_ended: {
                    status: 'no_show',
                    label: 'Tidak Hadir',
                    note: 'Pasien tidak hadir di pendaftaran asal.',
                },
            }),
        );

        const note = document.querySelector(
            '[data-test="approval-sheet-original-ended"]',
        );

        expect(note?.textContent).toContain(
            'Pasien tidak hadir di pendaftaran asal.',
        );
        expect(note?.getAttribute('role')).not.toBe('alert');
        expect(screen.getByRole('button', { name: 'Setujui' })).not.toBeNull();
        expect(screen.getByRole('button', { name: 'Tolak' })).not.toBeNull();
    });

    it('original_ended null → tanpa catatan', () => {
        renderSheet(approval());

        expect(
            document.querySelector(
                '[data-test="approval-sheet-original-ended"]',
            ),
        ).toBeNull();
    });
});

// D-402: isi sheet detail dibuktikan di sini (dulu Browser `AppointmentApprovalFlowTest` "BOOK-14, D-122: klik baris membuka
// sheet detail ..."); di Browser tinggal alur klik baris → sheet → tautan detail.
describe('ApprovalSheet isi detail (BOOK-14, D-122, D-142 butir 6)', () => {
    it('pasien, sesi, sisa kuota, riwayat, dua aksi, dan tautan "Lihat detail"', () => {
        const base = approval();

        renderSheet(
            approval({
                patient: {
                    id: 1,
                    name: 'Siti Aminah',
                    medical_record_number: 'RM-2036-00007',
                },
                session: {
                    ...base.session,
                    capacity: 5,
                    filled_capacity: 2,
                    remaining_capacity: 3,
                },
                events: [
                    {
                        id: 1,
                        event_type: 'status_changed',
                        event_type_label: 'Status berubah',
                        from_status: null,
                        from_status_label: null,
                        to_status: 'pending_approval',
                        to_status_label: 'Menunggu Persetujuan',
                        from_sort_order: null,
                        to_sort_order: null,
                        reason: null,
                        occurred_at: '2036-11-01T02:15:00.000000Z',
                    },
                ],
            }),
        );

        const text = (testId: string) =>
            document.querySelector(`[data-test="${testId}"]`)?.textContent;

        expect(document.querySelector('h2')?.textContent).toBe('Siti Aminah');
        expect(document.body.textContent).toContain(
            'BK-20361110-0005 · Diajukan 1 Nov 2036, 09.15 WIB',
        );
        expect(
            document.querySelector(
                '[data-slot="sheet-header"] [data-slot="badge"]',
            )?.textContent,
        ).toBe('Menunggu Persetujuan');

        for (const part of ['Pasien', 'RM-2036-00007', 'Online']) {
            expect(text('approval-sheet-patient')).toContain(part);
        }

        for (const part of [
            'drg. Heidi Mariska',
            'Cabang Cempaka',
            '10 Nov 2036',
            '08.00–08.30 WIB',
            'Dibuka',
        ]) {
            expect(text('approval-sheet-session')).toContain(part);
        }

        expect(text('approval-sheet-capacity')).toBe(
            'Sisa kuota3 dari 5sisa kuota',
        );

        for (const part of [
            'Riwayat',
            'Status berubah',
            '— → Menunggu Persetujuan',
            '1 Nov 2036, 09.15 WIB',
        ]) {
            expect(text('approval-sheet-history')).toContain(part);
        }

        expect(text('sheet-approve-button')).toBe('Setujui');
        expect(text('sheet-reject-button')).toBe('Tolak');
        expect(text('approval-sheet-detail-link')).toContain('Lihat detail');
        expect(
            document
                .querySelector('[data-test="approval-sheet-detail-link"]')
                ?.getAttribute('href'),
        ).toBe('/staff/appointments/5');
    });
});
