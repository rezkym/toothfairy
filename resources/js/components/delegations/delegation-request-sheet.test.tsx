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
import { DelegationRequestSheet } from '@/components/delegations/delegation-request-sheet';

// Harapan: domains/06-clinical-records/ui.md §2.6 (Dokter: detail permintaan di sheet dengan "Setujui" (isi apa adanya, tanpa form ubah) + "Tolak"
// (outline merah → dialog catatan)), design/04-components/05-overlays-feedback.md §2 (sheet: judul, isi bergulir, footer menempel), design/04-components/02-cards-alerts-badges.md §8.2 (pending warning),
// §9.4 (422 aturan bisnis = alert danger di tempat), kontrak item `requests` D-173, teks D-174 (judul = nama asisten,
// deskripsi "Permintaan delegasi edit · {cabang}", label baris, "Izin tampilan", "Alasan").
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

const onApprove = vi.fn();
const onReject = vi.fn();

beforeEach(() => {
    vi.stubGlobal('matchMedia', () => ({
        matches: false,
        addEventListener: () => {},
        removeEventListener: () => {},
    }));
});

afterEach(() => {
    cleanup();
    onApprove.mockReset();
    onReject.mockReset();
    vi.unstubAllGlobals();
});

function renderSheet(
    request: DelegationRequest = PENDING,
    error: string | null = null,
) {
    return render(
        <DelegationRequestSheet
            request={request}
            open
            error={error}
            processing={false}
            onOpenChange={() => {}}
            onCloseAutoFocus={() => {}}
            onApprove={onApprove}
            onReject={onReject}
        />,
    );
}

function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test="${id}" tidak ditemukan`);
    }

    return element;
}

describe('DelegationRequestSheet (D-172, D-173, D-174)', () => {
    it('judul nama asisten, deskripsi cabang, badge Menunggu, isi permintaan apa adanya tanpa kontrol ubah', () => {
        renderSheet();

        expect(
            screen.getByRole('dialog', { name: 'Sari Asisten' }),
        ).not.toBeNull();
        expect(
            screen.getByText('Permintaan delegasi edit · Cabang Makassar'),
        ).not.toBeNull();
        const sheet = byTest('delegation-request-sheet');
        expect(sheet.querySelector('[data-slot="badge"]')?.textContent).toBe(
            'Menunggu',
        );
        expect(sheet.textContent).toContain('Cabang Makassar');
        expect(sheet.textContent).toContain('20 Nov 2036, 17.00 WITA');
        expect(sheet.textContent).toContain('Keluhan');
        expect(sheet.textContent).toContain('Odontogram');
        expect(sheet.textContent).toContain('Izin tampilan');
        expect(sheet.textContent).toContain(
            'Boleh mengatur apa yang dilihat pasien',
        );
        expect(byTest('delegation-request-sheet-reason').textContent).toBe(
            'Membantu melengkapi catatan.',
        );
        expect(sheet.querySelector('input, textarea, [role="checkbox"]')).toBe(
            null,
        );
    });

    it('tanpa field dan tanpa izin tampilan menulis "—" dan "Tidak"', () => {
        renderSheet({
            ...PENDING,
            requested_fields: [],
            can_manage_visibility: false,
        });

        expect(byTest('delegation-request-sheet-fields').textContent).toBe('—');
        expect(byTest('delegation-request-sheet-visibility').textContent).toBe(
            'Tidak',
        );
    });

    it('Setujui (utama) dan Tolak (outline merah) memanggil handler', () => {
        renderSheet();

        fireEvent.click(screen.getByRole('button', { name: 'Setujui' }));
        const reject = screen.getByRole('button', { name: 'Tolak' });
        // Warna merah tulisan dibuktikan Browser sebagai warna terhitung dari token --danger-foreground: StaffDelegationsIndexTest "domains/06-clinical-records/spec.md §4.8, D-172, … Tolak → dialog" [D-404].
        fireEvent.click(reject);

        expect(onApprove).toHaveBeenCalledTimes(1);
        expect(onReject).toHaveBeenCalledTimes(1);
    });

    it('galat 422 approve tampil sebagai alert danger di sheet', () => {
        renderSheet(PENDING, 'Permintaan delegasi ini sudah diputuskan.');

        expect(byTest('delegation-request-error').textContent).toBe(
            'Permintaan delegasi ini sudah diputuskan.',
        );
        expect(byTest('delegation-request-error').getAttribute('role')).toBe(
            'alert',
        );
    });
});
