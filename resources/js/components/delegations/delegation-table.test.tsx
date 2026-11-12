import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import type { Delegation } from '@/components/delegations/delegation-options';
import { DelegationTable } from '@/components/delegations/delegation-table';

afterEach(cleanup);

/** Elemen dengan `data-test` (konvensi proyek; bukan `data-testid`). */
function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test="${id}" tidak ditemukan`);
    }

    return element;
}

// Harapan: design/06 §4 baris `staff/delegations/index` (tabel asisten, field chip neutral, cabang, berlaku sampai,
// badge; cabut = dialog), design/04 §5.2 (DelegationStatus: active success, kedaluwarsa/dicabut neutral), design/07 §3
// (tanggal + jam + zona cabang), kontrak StaffDelegationResource D-170 (03-system-design §2.2; Cabut bila status ≠ revoked),
// teks D-171 (c) (kolom, kosong, chip izin tampilan = teks D-25, aria-label Cabut).
const ACTIVE: Delegation = {
    id: 5,
    assistant_name: 'Sari Asisten',
    branch_id: 2,
    branch_name: 'Cabang Makassar',
    branch_timezone: 'Asia/Makassar',
    allowed_fields: [
        { value: 'complaint', label: 'Keluhan' },
        { value: 'diagnosis', label: 'Diagnosis' },
    ],
    can_manage_visibility: false,
    valid_until: '2026-11-20T09:00:00.000000Z',
    status: 'active',
    status_label: 'Aktif',
};

const VISIBILITY_ONLY: Delegation = {
    ...ACTIVE,
    id: 4,
    assistant_name: 'Budi Asisten',
    branch_name: 'Cabang Cempaka',
    branch_timezone: 'Asia/Jakarta',
    allowed_fields: [],
    can_manage_visibility: true,
    status: 'expired',
    status_label: 'Kedaluwarsa',
};

const REVOKED: Delegation = {
    ...ACTIVE,
    id: 3,
    assistant_name: 'Citra Lama',
    status: 'revoked',
    status_label: 'Dicabut',
};

function renderTable(delegations: Delegation[], onRevoke = vi.fn()) {
    render(<DelegationTable delegations={delegations} onRevoke={onRevoke} />);

    return onRevoke;
}

describe('DelegationTable (D-170, D-171)', () => {
    it('header kolom Asisten, Field, Cabang, Berlaku sampai, Status', () => {
        renderTable([ACTIVE]);

        const headers = [...document.querySelectorAll('thead th')].map(
            (th) => th.textContent,
        );

        expect(headers).toEqual([
            'Asisten',
            'Field',
            'Cabang',
            'Berlaku sampai',
            'Status',
            'Aksi',
        ]);
    });

    it('baris berisi nama, chip field neutral, cabang, berlaku sampai di zona cabang + singkatan, badge label server', () => {
        renderTable([ACTIVE]);

        expect(byTest('delegation-5').textContent).toContain('Sari Asisten');
        const chips = [
            ...byTest('delegation-5-fields').querySelectorAll(
                '[data-slot="badge"]',
            ),
        ];
        expect(chips.map((chip) => chip.textContent)).toEqual([
            'Keluhan',
            'Diagnosis',
        ]);
        chips.forEach((chip) => expect(chip.className).toContain('bg-muted'));
        expect(byTest('delegation-5-branch').textContent).toBe(
            'Cabang Makassar',
        );
        expect(byTest('delegation-5-valid-until').textContent).toContain(
            '20 Nov 2026, 17.00 WITA',
        );
        const badge = byTest('delegation-5-status').querySelector(
            '[data-slot="badge"]',
        );
        expect(badge?.textContent).toBe('Aktif');
        expect(badge?.className).toContain('bg-success-soft');
    });

    it('izin tampilan tampil sebagai chip neutral bertuliskan teks D-25; kedaluwarsa = badge neutral', () => {
        renderTable([VISIBILITY_ONLY]);

        const chips = [
            ...byTest('delegation-4-fields').querySelectorAll(
                '[data-slot="badge"]',
            ),
        ];
        expect(chips.map((chip) => chip.textContent)).toEqual([
            'Boleh mengatur apa yang dilihat pasien',
        ]);
        expect(chips[0].className).toContain('bg-muted');
        const badge = byTest('delegation-4-status').querySelector(
            '[data-slot="badge"]',
        );
        expect(badge?.textContent).toBe('Kedaluwarsa');
        expect(badge?.className).toContain('bg-muted');
        expect(byTest('delegation-4-valid-until').textContent).toContain(
            '20 Nov 2026, 16.00 WIB',
        );
    });

    it('tombol Cabut ada untuk Aktif dan Kedaluwarsa, tidak ada untuk Dicabut; badge Dicabut neutral', () => {
        renderTable([ACTIVE, VISIBILITY_ONLY, REVOKED]);

        expect(
            screen.getByRole('button', { name: 'Cabut delegasi Sari Asisten' }),
        ).not.toBeNull();
        expect(
            screen.getByRole('button', { name: 'Cabut delegasi Budi Asisten' }),
        ).not.toBeNull();
        expect(
            screen.queryByRole('button', { name: 'Cabut delegasi Citra Lama' }),
        ).toBeNull();
        expect(
            byTest('delegation-3-status').querySelector('[data-slot="badge"]')
                ?.className,
        ).toContain('bg-muted');
    });

    it('menekan Cabut memanggil onRevoke dengan ID delegasi', () => {
        const onRevoke = renderTable([ACTIVE]);

        fireEvent.click(byTest('revoke-delegation-5'));

        expect(onRevoke).toHaveBeenCalledWith(5);
        expect(byTest('revoke-delegation-5').textContent).toBe('Cabut');
    });

    it('tanpa delegasi menampilkan teks kosong dan tanpa baris', () => {
        renderTable([]);

        expect(byTest('delegation-empty').textContent).toBe(
            'Belum ada delegasi. Beri delegasi agar asisten dapat mengubah catatan medis tertentu.',
        );
        expect(document.querySelectorAll('tbody tr')).toHaveLength(0);
    });
});

// Harapan: design/06 §4 (Asisten: tabel delegasi miliknya), kontrak AssistantDelegationResource D-173 (+ doctor_id,
// doctor_name; asisten tidak punya hak Cabut), teks D-174 (kolom "Dokter", teks kosong asisten).
describe('DelegationTable audiens asisten (D-173, D-174)', () => {
    const MINE = { ...ACTIVE, doctor_id: 9, doctor_name: 'drg. Rina' };

    it('kolom Dokter menggantikan Asisten, baris menyebut nama dokter, tanpa tombol Cabut dan tanpa kolom aksi', () => {
        render(<DelegationTable audience="assistant" delegations={[MINE]} />);

        const headers = [
            ...byTest('delegation-table').querySelectorAll('th'),
        ].map((th) => th.textContent);
        expect(headers).toEqual([
            'Dokter',
            'Field',
            'Cabang',
            'Berlaku sampai',
            'Status',
        ]);
        expect(byTest('delegation-5').textContent).toContain('drg. Rina');
        expect(byTest('delegation-5').textContent).not.toContain(
            'Sari Asisten',
        );
        expect(screen.queryByRole('button', { name: /Cabut/ })).toBeNull();
        expect(byTest('delegation-5-status').textContent).toBe('Aktif');
    });

    it('tanpa delegasi menampilkan teks kosong asisten', () => {
        render(<DelegationTable audience="assistant" delegations={[]} />);

        expect(byTest('delegation-empty').textContent).toBe(
            'Belum ada delegasi. Minta izin edit bila Anda perlu mengubah catatan medis tertentu.',
        );
    });
});
