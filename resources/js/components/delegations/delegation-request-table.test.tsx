import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import type { DelegationRequest } from '@/components/delegations/delegation-options';
import { DelegationRequestTable } from '@/components/delegations/delegation-request-table';

afterEach(cleanup);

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

/** Elemen dengan `data-test` (konvensi proyek; bukan `data-testid`). */
function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test="${id}" tidak ditemukan`);
    }

    return element;
}

// Harapan: design/06 §4 baris `staff/delegations/index` (Dokter: seksi "Permintaan" — daftar baris asisten, field diminta
// (chip neutral), cabang, berlaku sampai, centang visibilitas, alasan, badge `DelegationRequestStatus`; detail di sheet),
// design/04 §5.2 (pending warning), design/07 §3 (tanggal + jam + zona cabang), kontrak item `requests` D-173, teks D-174
// (kolom, chip izin tampilan = teks D-25, pembuka sheet "Lihat permintaan {nama}" tanpa Setujui per baris).
const PENDING: DelegationRequest = {
    id: 7,
    doctor_id: 5,
    doctor_name: 'drg. Rina',
    assistant_name: 'Sari Asisten',
    branch_id: 2,
    branch_name: 'Cabang Makassar',
    branch_timezone: 'Asia/Makassar',
    requested_fields: [
        { value: 'complaint', label: 'Keluhan' },
        { value: 'odontogram', label: 'Odontogram' },
    ],
    requested_valid_until: '2036-11-20T09:00:00.000000Z',
    can_manage_visibility: true,
    reason: 'Membantu melengkapi catatan.',
    status: 'pending',
    status_label: 'Menunggu',
    review_note: null,
};

describe('DelegationRequestTable (D-173, D-174)', () => {
    it('header kolom Asisten, Field, Cabang, Berlaku sampai, Alasan, Status (+ Aksi tersembunyi)', () => {
        render(
            <DelegationRequestTable requests={[PENDING]} onOpen={vi.fn()} />,
        );

        const headers = [
            ...byTest('delegation-request-table').querySelectorAll('th'),
        ].map((th) => th.textContent);
        expect(headers).toEqual([
            'Asisten',
            'Field',
            'Cabang',
            'Berlaku sampai',
            'Alasan',
            'Status',
        ]);
    });

    it('baris berisi nama, chip field + izin tampilan, cabang, berlaku sampai zona cabang, alasan, badge Menunggu warning', () => {
        render(
            <DelegationRequestTable requests={[PENDING]} onOpen={vi.fn()} />,
        );

        expect(byTest('delegation-request-7').textContent).toContain(
            'Sari Asisten',
        );
        const chips = [
            ...byTest('delegation-request-7-fields').querySelectorAll(
                '[data-slot="badge"]',
            ),
        ];
        expect(chips.map((chip) => chip.textContent)).toEqual([
            'Keluhan',
            'Odontogram',
            'Boleh mengatur apa yang dilihat pasien',
        ]);
        chips.forEach((chip) => expect(chip.className).toContain('bg-muted'));
        expect(byTest('delegation-request-7-branch').textContent).toBe(
            'Cabang Makassar',
        );
        expect(
            byTest('delegation-request-7-valid-until').textContent,
        ).toContain('20 Nov 2036, 17.00 WITA');
        expect(byTest('delegation-request-7-reason').textContent).toBe(
            'Membantu melengkapi catatan.',
        );
        const badge = byTest('delegation-request-7-status').querySelector(
            '[data-slot="badge"]',
        );
        expect(badge?.textContent).toBe('Menunggu');
        expect(badge?.className).toContain('bg-warning-soft');
        expect(screen.queryByRole('button', { name: /Setujui/ })).toBeNull();
    });

    it('tombol nama "Lihat permintaan {nama}" dan klik baris membuka detail lewat onOpen', () => {
        const onOpen = vi.fn();
        render(<DelegationRequestTable requests={[PENDING]} onOpen={onOpen} />);

        fireEvent.click(
            screen.getByRole('button', {
                name: 'Lihat permintaan Sari Asisten',
            }),
        );
        fireEvent.click(byTest('delegation-request-7-branch'));

        expect(onOpen).toHaveBeenCalledTimes(2);
        expect(onOpen).toHaveBeenCalledWith(7);
    });
});
