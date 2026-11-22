import { cleanup, render } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import type { DelegationRequest } from '@/components/delegations/delegation-options';
import { MyDelegationRequestList } from '@/components/delegations/my-delegation-request-list';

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

function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test="${id}" tidak ditemukan`);
    }

    return element;
}

// Harapan: design/06 §4 (Asisten: daftar permintaannya — status, catatan penolakan), design/04 §5.2
// (DelegationRequestStatus: Menunggu warning, Disetujui success, Ditolak danger), design/07 §3, kontrak `myRequests` D-173,
// teks D-174 (kolom, "Catatan penolakan: …", teks kosong).
const BASE: DelegationRequest = {
    id: 3,
    doctor_id: 5,
    doctor_name: 'drg. Rina',
    assistant_name: 'Sari Asisten',
    branch_id: 2,
    branch_name: 'Cabang Makassar',
    branch_timezone: 'Asia/Makassar',
    requested_fields: [{ value: 'diagnosis', label: 'Diagnosis' }],
    requested_valid_until: '2036-11-20T09:00:00.000000Z',
    can_manage_visibility: false,
    reason: 'Alasan.',
    status: 'pending',
    status_label: 'Menunggu',
    review_note: null,
};

const REQUESTS: DelegationRequest[] = [
    BASE,
    { ...BASE, id: 2, status: 'approved', status_label: 'Disetujui' },
    {
        ...BASE,
        id: 1,
        status: 'rejected',
        status_label: 'Ditolak',
        review_note: 'Belum perlu.',
        requested_fields: [],
        can_manage_visibility: true,
    },
];

describe('MyDelegationRequestList (D-173, D-174)', () => {
    it('header kolom Dokter, Field, Cabang, Berlaku sampai, Status', () => {
        render(<MyDelegationRequestList requests={REQUESTS} />);

        expect(
            [
                ...byTest('my-delegation-request-table').querySelectorAll('th'),
            ].map((th) => th.textContent),
        ).toEqual(['Dokter', 'Field', 'Cabang', 'Berlaku sampai', 'Status']);
    });

    it('baris: dokter, chip field, cabang, berlaku sampai zona cabang, badge tone sesuai status', () => {
        render(<MyDelegationRequestList requests={REQUESTS} />);

        expect(byTest('my-delegation-request-3-doctor').textContent).toBe(
            'drg. Rina',
        );
        expect(byTest('my-delegation-request-3-fields').textContent).toBe(
            'Diagnosis',
        );
        expect(byTest('my-delegation-request-1-fields').textContent).toBe(
            'Boleh mengatur apa yang dilihat pasien',
        );
        expect(byTest('my-delegation-request-3-branch').textContent).toBe(
            'Cabang Makassar',
        );
        expect(
            byTest('my-delegation-request-3-valid-until').textContent,
        ).toContain('20 Nov 2036, 17.00 WITA');
        const tone = (id: number) =>
            byTest(`my-delegation-request-${id}-status`).querySelector(
                '[data-slot="badge"]',
            );
        expect(tone(3)?.textContent).toBe('Menunggu');
        expect(tone(3)?.className).toContain('bg-warning-soft');
        expect(tone(2)?.textContent).toBe('Disetujui');
        expect(tone(2)?.className).toContain('bg-success-soft');
        expect(tone(1)?.textContent).toBe('Ditolak');
        expect(tone(1)?.className).toContain('bg-danger-soft');
    });

    it('catatan penolakan hanya untuk Ditolak', () => {
        render(<MyDelegationRequestList requests={REQUESTS} />);

        expect(byTest('my-delegation-request-1-review-note').textContent).toBe(
            'Catatan penolakan: Belum perlu.',
        );
        expect(
            document.querySelector(
                '[data-test="my-delegation-request-3-review-note"]',
            ),
        ).toBeNull();
    });

    it('tanpa permintaan menampilkan teks kosong', () => {
        render(<MyDelegationRequestList requests={[]} />);

        expect(byTest('my-delegation-request-empty').textContent).toBe(
            'Belum ada permintaan delegasi.',
        );
    });
});
