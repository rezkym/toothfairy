import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ComponentProps } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { AssistantDelegationTable } from '@/components/delegations/assistant-delegation-table';
import type {
    AssistantDelegation,
    Delegation,
} from '@/components/delegations/delegation-options';
import { DelegationTable } from '@/components/delegations/delegation-table';
import { singlePage } from '@/components/paginated';

const { get, pageState } = vi.hoisted(() => ({
    get: vi.fn(),
    pageState: { url: '/staff/delegations' },
}));

vi.mock('@inertiajs/react', () => ({
    router: { get },
    usePage: () => ({ url: pageState.url }),
    Link: ({ href, children, ...props }: ComponentProps<'a'>) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

beforeEach(() => {
    get.mockReset();
    pageState.url = '/staff/delegations';
});

afterEach(cleanup);

/** Judul kolom tanpa kolom pilih baris (kotak pilih tidak bertulisan). */
function headerTitles(table: string): string[] {
    return [...byTest(table).querySelectorAll('thead th')].flatMap((header) =>
        header.textContent === '' ? [] : [header.textContent ?? ''],
    );
}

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

function renderTable(
    delegations: Delegation[],
    onRevoke = vi.fn(),
    isFiltered = false,
) {
    render(
        <DelegationTable
            delegations={singlePage(delegations)}
            onRevoke={onRevoke}
            isFiltered={isFiltered}
        />,
    );

    return onRevoke;
}

describe('DelegationTable (D-170, D-171)', () => {
    it('header kolom Asisten, Field, Cabang, Berlaku sampai, Status, Aksi; hanya Asisten, Cabang, Berlaku sampai yang dapat diurutkan (D-265)', () => {
        renderTable([ACTIVE]);

        expect(headerTitles('delegation-table')).toEqual(
            [
                'Asisten',
                'Field',
                'Cabang',
                'Berlaku sampai',
                'Status',
                'Aksi',
            ].map((title) => expect.stringMatching(`^${title}`)),
        );
        for (const title of ['Asisten', 'Cabang', 'Berlaku sampai']) {
            expect(
                screen.getByRole('button', { name: `Urutkan ${title}` }),
            ).toBeTruthy();
        }
        for (const title of ['Field', 'Status', 'Aksi']) {
            expect(
                screen.queryByRole('button', { name: `Urutkan ${title}` }),
            ).toBeNull();
        }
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

    it('tanpa delegasi menampilkan teks kosong menggantikan tabel; teks lain bila ada kata cari', () => {
        renderTable([]);

        expect(byTest('delegation-empty').textContent).toBe(
            'Belum ada delegasi. Beri delegasi agar asisten dapat mengubah catatan medis tertentu.',
        );
        expect(document.querySelector('table')).toBeNull();
        cleanup();

        renderTable([], vi.fn(), true);
        expect(byTest('delegation-empty').textContent).toBe(
            'Tidak ada delegasi yang cocok. Periksa kata kunci.',
        );
    });

    it('klik judul: kunci delegations_*; q dan kunci daftar permintaan terbawa, delegations_page dibuang', () => {
        pageState.url =
            '/staff/delegations?q=Sari&delegations_page=2&requests_page=3&requests_sort=branch&requests_direction=desc';
        renderTable([ACTIVE]);

        fireEvent.click(
            screen.getByRole('button', { name: 'Urutkan Berlaku sampai' }),
        );

        expect(get).toHaveBeenCalledWith(
            '/staff/delegations',
            {
                q: 'Sari',
                requests_page: '3',
                requests_sort: 'branch',
                requests_direction: 'desc',
                delegations_sort: 'valid_until',
                delegations_direction: 'asc',
            },
            expect.objectContaining({
                preserveState: true,
                preserveScroll: true,
            }),
        );
    });

    it('aria-sort hanya mengikuti delegations_sort, bukan requests_sort', () => {
        pageState.url =
            '/staff/delegations?delegations_sort=assistant&delegations_direction=desc&requests_sort=branch&requests_direction=asc';
        renderTable([ACTIVE]);

        expect(
            screen
                .getByRole('columnheader', { name: /Asisten/ })
                .getAttribute('aria-sort'),
        ).toBe('descending');
        expect(
            screen
                .getByRole('columnheader', { name: /Cabang/ })
                .getAttribute('aria-sort'),
        ).toBe('none');
    });

    it('kotak pilih bernama "Pilih delegasi {nama}"; klik kotak tidak memanggil onRevoke', () => {
        const onRevoke = renderTable([ACTIVE, VISIBILITY_ONLY]);

        expect(byTest('delegation-table-selection').textContent).toBe(
            '0 dari 2 baris dipilih',
        );
        fireEvent.click(
            screen.getByRole('checkbox', {
                name: 'Pilih delegasi Sari Asisten',
            }),
        );

        expect(byTest('delegation-table-selection').textContent).toBe(
            '1 dari 2 baris dipilih',
        );
        expect(onRevoke).not.toHaveBeenCalled();
    });

    it('pilihan baris bertahan saat props disegarkan', () => {
        const element = (rows: Delegation[]) => (
            <DelegationTable
                delegations={singlePage(rows)}
                onRevoke={vi.fn()}
                isFiltered={false}
            />
        );
        const { rerender } = render(element([ACTIVE, VISIBILITY_ONLY]));

        fireEvent.click(
            screen.getByRole('checkbox', {
                name: 'Pilih delegasi Sari Asisten',
            }),
        );
        rerender(element([{ ...ACTIVE }, { ...VISIBILITY_ONLY }]));

        expect(byTest('delegation-table-selection').textContent).toBe(
            '1 dari 2 baris dipilih',
        );
    });

    it('paginasi berlabel "Halaman daftar delegasi" memakai kunci delegations_page', () => {
        render(
            <DelegationTable
                delegations={{
                    ...singlePage([ACTIVE]),
                    meta: { total: 21, last_page: 2, from: 1, to: 20 },
                    links: {
                        prev: null,
                        next: '/staff/delegations?delegations_page=2',
                    },
                }}
                onRevoke={vi.fn()}
                isFiltered={false}
            />,
        );

        expect(
            screen.getByRole('navigation', { name: 'Halaman daftar delegasi' }),
        ).toBeTruthy();
    });
});

// Harapan: design/06 §4 (Asisten: tabel delegasi miliknya), kontrak AssistantDelegationResource D-173 (+ doctor_id,
// doctor_name; asisten tidak punya hak Cabut), teks D-174 (kolom "Dokter", teks kosong asisten), D-265 (kunci `my_delegations_*`;
// Dokter, Cabang, Berlaku sampai dapat diurutkan; pilih baris).
describe('AssistantDelegationTable (D-173, D-174, D-265)', () => {
    const MINE: AssistantDelegation = {
        ...ACTIVE,
        doctor_id: 9,
        doctor_name: 'drg. Rina',
    };

    function renderMine(rows: AssistantDelegation[], isFiltered = false) {
        render(
            <AssistantDelegationTable
                delegations={singlePage(rows)}
                isFiltered={isFiltered}
            />,
        );
    }

    it('kolom Dokter menggantikan Asisten, baris menyebut nama dokter, tanpa tombol Cabut dan tanpa kolom aksi', () => {
        renderMine([MINE]);

        expect(headerTitles('delegation-table')).toEqual(
            ['Dokter', 'Field', 'Cabang', 'Berlaku sampai', 'Status'].map(
                (title) => expect.stringMatching(`^${title}`),
            ),
        );
        for (const title of ['Dokter', 'Cabang', 'Berlaku sampai']) {
            expect(
                screen.getByRole('button', { name: `Urutkan ${title}` }),
            ).toBeTruthy();
        }
        expect(byTest('delegation-5').textContent).toContain('drg. Rina');
        expect(byTest('delegation-5').textContent).not.toContain(
            'Sari Asisten',
        );
        expect(screen.queryByRole('button', { name: /Cabut/ })).toBeNull();
        expect(byTest('delegation-5-status').textContent).toBe('Aktif');
    });

    it('klik judul: kunci my_delegations_*; kunci daftar permintaan saya terbawa', () => {
        pageState.url =
            '/staff/delegations?q=Rina&my_delegations_page=2&my_requests_page=4&my_requests_sort=doctor&my_requests_direction=desc';
        renderMine([MINE]);

        fireEvent.click(screen.getByRole('button', { name: 'Urutkan Dokter' }));

        expect(get).toHaveBeenCalledWith(
            '/staff/delegations',
            {
                q: 'Rina',
                my_requests_page: '4',
                my_requests_sort: 'doctor',
                my_requests_direction: 'desc',
                my_delegations_sort: 'doctor',
                my_delegations_direction: 'asc',
            },
            expect.anything(),
        );
    });

    it('kotak pilih bernama "Pilih delegasi {nama dokter}"', () => {
        renderMine([MINE]);

        fireEvent.click(
            screen.getByRole('checkbox', { name: 'Pilih delegasi drg. Rina' }),
        );

        expect(byTest('delegation-table-selection').textContent).toBe(
            '1 dari 1 baris dipilih',
        );
    });

    it('tanpa delegasi menampilkan teks kosong asisten', () => {
        renderMine([]);

        expect(byTest('delegation-empty').textContent).toBe(
            'Belum ada delegasi. Minta izin edit bila Anda perlu mengubah catatan medis tertentu.',
        );
    });
});
