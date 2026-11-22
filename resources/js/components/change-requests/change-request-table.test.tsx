import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { changeRequest } from '@/components/change-requests/change-request-fixture';
import { ChangeRequestTable } from '@/components/change-requests/change-request-table';

// Harapan: design/06 §4 (tabel: pasien, field, pengaju, waktu, badge; asisten melihat alasan penolakan), design/04 §5.2
// (`ChangeRequestStatus` pending warning, approved success, rejected/conflict danger), §7.1 (header, identitas paling
// tegas), kontrak item D-176, teks D-177 b/c (kolom "Pasien" + baris "No. RM", "Field" chip neutral, "Pengaju", "Waktu"
// di zona cabang, "Status"; nama = tombol "Lihat permintaan {pasien}"; "Catatan penolakan: {catatan}").
const onOpen = vi.fn();

afterEach(() => {
    cleanup();
    onOpen.mockReset();
});

beforeEach(() => {
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    );
});

function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test="${id}" tidak ditemukan`);
    }

    return element;
}

describe('ChangeRequestTable (D-176, D-177)', () => {
    it('header kolom Pasien, Field, Pengaju, Waktu, Status', () => {
        render(
            <ChangeRequestTable
                changeRequests={[changeRequest()]}
                onOpen={onOpen}
            />,
        );

        const headers = [...document.querySelectorAll('thead th')].map(
            (node) => node.textContent,
        );
        expect(headers).toEqual([
            'Pasien',
            'Field',
            'Pengaju',
            'Waktu',
            'Status',
        ]);
    });

    it('baris: pasien + No. RM, chip neutral per field (termasuk Catatan internal), pengaju, waktu zona cabang, badge warning', () => {
        render(
            <ChangeRequestTable
                changeRequests={[changeRequest()]}
                onOpen={onOpen}
            />,
        );

        expect(byTest('change-request-9').textContent).toContain('Siti Aminah');
        expect(byTest('change-request-9').textContent).toContain(
            'No. RM RM-2036-00001',
        );
        const chips = [
            ...byTest('change-request-9-fields').querySelectorAll(
                '[data-slot="badge"]',
            ),
        ];
        expect(chips.map((chip) => chip.textContent)).toEqual([
            'Keluhan',
            'Catatan internal',
        ]);
        expect(chips[0].className).toContain('text-neutral-foreground');
        expect(byTest('change-request-9-requester').textContent).toBe(
            'Sari Asisten',
        );
        expect(byTest('change-request-9-created').textContent).toContain(
            '10 Nov 2036, 11.00 WITA',
        );
        const badge = byTest('change-request-9-status').querySelector(
            '[data-slot="badge"]',
        );
        expect(badge?.textContent).toBe('Menunggu');
        expect(badge?.className).toContain('text-warning-foreground');
    });

    it.each([
        ['approved', 'Disetujui', 'text-success-foreground'],
        ['rejected', 'Ditolak', 'text-danger-foreground'],
        ['conflict', 'Konflik', 'text-danger-foreground'],
    ] as const)('tone badge %s = design/04 §5.2', (status, label, tone) => {
        render(
            <ChangeRequestTable
                changeRequests={[
                    changeRequest({
                        status,
                        status_label: label,
                        can: { approve: false, reject: false },
                    }),
                ]}
                onOpen={onOpen}
            />,
        );

        const badge = byTest('change-request-9-status').querySelector(
            '[data-slot="badge"]',
        );
        expect(badge?.textContent).toBe(label);
        expect(badge?.className).toContain(tone);
    });

    it('baris Ditolak menampilkan "Catatan penolakan: {catatan}"; status lain tidak', () => {
        render(
            <ChangeRequestTable
                changeRequests={[
                    changeRequest({
                        status: 'rejected',
                        status_label: 'Ditolak',
                        review_note: 'Data sudah benar.',
                        can: { approve: false, reject: false },
                    }),
                    changeRequest({ id: 10 }),
                ]}
                onOpen={onOpen}
            />,
        );

        expect(byTest('change-request-9-review-note').textContent).toBe(
            'Catatan penolakan: Data sudah benar.',
        );
        expect(
            document.querySelector(
                '[data-test="change-request-10-review-note"]',
            ),
        ).toBeNull();
    });

    it('tombol nama berlabel "Lihat permintaan {pasien}" dan klik baris membuka detail', () => {
        render(
            <ChangeRequestTable
                changeRequests={[changeRequest()]}
                onOpen={onOpen}
            />,
        );

        fireEvent.click(
            screen.getByRole('button', {
                name: 'Lihat permintaan Siti Aminah',
            }),
        );
        fireEvent.click(byTest('change-request-9-requester'));

        expect(onOpen).toHaveBeenNthCalledWith(1, 9);
        expect(onOpen).toHaveBeenNthCalledWith(2, 9);
        expect(onOpen).toHaveBeenCalledTimes(2);
    });
});
