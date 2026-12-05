import { cleanup, render, screen } from '@testing-library/react';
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
    DelegationRequest,
} from '@/components/delegations/delegation-options';
import { DelegationRequestTable } from '@/components/delegations/delegation-request-table';
import { DelegationTable } from '@/components/delegations/delegation-table';
import { MyDelegationRequestList } from '@/components/delegations/my-delegation-request-list';
import { singlePage } from '@/components/paginated';

vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn() },
    usePage: () => ({ url: '/staff/delegations' }),
    Link: ({ href, children, ...props }: ComponentProps<'a'>) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

beforeEach(() => {
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
    vi.stubGlobal('matchMedia', () => ({
        matches: false,
        addEventListener: () => {},
        removeEventListener: () => {},
    }));
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

// Harapan: D-333 (keputusan user 2 Des 2026: tabel kembali ke layout bawaan dengan semua kolom; tombol Detail dan dialognya
// dihapus, mengganti D-332 butir 1–4): keempat tabel memakai patokan lebar layar (`md:`), bukan lebar kolom (`@table:`),
// menampilkan Field, Cabang (dan Alasan di permintaan dokter) dan tidak punya tombol Detail.
const DELEGATION: Delegation = {
    id: 5,
    assistant_name: 'Sari Asisten',
    branch_id: 2,
    branch_name: 'Cabang Makassar',
    branch_timezone: 'Asia/Makassar',
    allowed_fields: [{ value: 'complaint', label: 'Keluhan' }],
    can_manage_visibility: false,
    valid_until: '2036-11-20T09:00:00.000000Z',
    status: 'active',
    status_label: 'Aktif',
};

const MINE: AssistantDelegation = {
    ...DELEGATION,
    id: 6,
    doctor_id: 3,
    doctor_name: 'drg. Edrizal',
};

const REQUEST: DelegationRequest = {
    id: 8,
    doctor_id: 3,
    doctor_name: 'drg. Edrizal',
    assistant_name: 'Sari Asisten',
    branch_id: 2,
    branch_name: 'Cabang Makassar',
    branch_timezone: 'Asia/Makassar',
    requested_fields: [{ value: 'complaint', label: 'Keluhan' }],
    requested_valid_until: '2036-11-20T09:00:00.000000Z',
    can_manage_visibility: false,
    reason: 'Membantu melengkapi catatan kunjungan.',
    status: 'pending',
    status_label: 'Menunggu',
    review_note: null,
};

function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test="${id}" tidak ditemukan`);
    }

    return element;
}

function renderAll(): void {
    render(
        <>
            <DelegationTable
                delegations={singlePage([DELEGATION])}
                onRevoke={vi.fn()}
                isFiltered={false}
            />
            <AssistantDelegationTable
                delegations={singlePage([MINE])}
                isFiltered={false}
            />
            <DelegationRequestTable
                requests={singlePage([REQUEST])}
                onOpen={vi.fn()}
                isFiltered={false}
            />
            <MyDelegationRequestList
                requests={singlePage([{ ...REQUEST, id: 9 }])}
            />
        </>,
    );
}

function headTitles(table: string): string[] {
    return [...byTest(table).querySelectorAll('thead th')].map(
        (element) => element.textContent ?? '',
    );
}

describe('keempat tabel delegasi — kolom lengkap, tanpa Detail (D-333)', () => {
    it('Delegasi dokter/asisten dan Permintaan asisten memuat Field dan Cabang; permintaan dokter juga Alasan', () => {
        renderAll();
        const assistant = [
            ...document.querySelectorAll('[data-test="delegation-table"]'),
        ][1];

        for (const titles of [
            headTitles('delegation-table'),
            [...assistant.querySelectorAll('thead th')].map(
                (th) => th.textContent ?? '',
            ),
            headTitles('delegation-request-table'),
            headTitles('my-delegation-request-table'),
        ]) {
            expect(titles.some((title) => title.startsWith('Field'))).toBe(
                true,
            );
            expect(titles.some((title) => title.startsWith('Cabang'))).toBe(
                true,
            );
        }
        expect(
            headTitles('delegation-request-table').some((title) =>
                title.startsWith('Alasan'),
            ),
        ).toBe(true);
    });

    it('tidak ada tombol Detail dan tidak ada kelas @table atau @container (bentuk tabel mengikuti lebar layar)', () => {
        renderAll();

        expect(screen.queryByRole('button', { name: /detail/i })).toBeNull();
        expect(
            document.querySelector('[data-test^="view-delegation-detail"]'),
        ).toBeNull();
        expect(document.body.innerHTML).not.toContain('@table');
        expect(document.querySelector('.\\@container')).toBeNull();
    });

    it('kolom Field, Cabang, dan Alasan tidak disembunyikan di bentuk tabel', () => {
        renderAll();

        for (const id of [
            'delegation-5-fields',
            'delegation-5-branch',
            'delegation-request-8-fields',
            'delegation-request-8-branch',
            'delegation-request-8-reason',
        ]) {
            expect(byTest(id).className, id).not.toContain('hidden');
        }
    });
});

// P3 (R5, D-332, dipertahankan D-333): baris hanya boleh terpotong di antara tanggal dan jam, tidak di antara jam dan zona;
// sel tidak nowrap karena membuat sisa lebar tabel terlalu sempit. Patokan kini `md:` (768px), bukan `@table:`.
describe('sel "Berlaku sampai" — pemotongan baris terkendali (D-332 P3, D-333)', () => {
    it('keempat tabel: tanggal dan "jam + zona" tiap satu span md:whitespace-nowrap; sel tidak nowrap; teks identik', () => {
        renderAll();

        for (const id of [
            'delegation-5-valid-until',
            'delegation-6-valid-until',
            'delegation-request-8-valid-until',
            'my-delegation-request-9-valid-until',
        ]) {
            const cell = byTest(id);
            const spans = [
                ...cell.querySelectorAll('span.md\\:whitespace-nowrap'),
            ];

            expect(cell.classList.contains('md:whitespace-nowrap'), id).toBe(
                false,
            );
            expect(
                spans.map((span) => span.textContent),
                id,
            ).toEqual(['20 Nov 2036,', '17.00 WITA']);
            expect(cell.textContent, id).toBe(
                'Berlaku sampai: 20 Nov 2036, 17.00 WITA',
            );
        }
    });
});
