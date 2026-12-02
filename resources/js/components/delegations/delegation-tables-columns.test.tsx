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

// Harapan: D-332 (keputusan user 2 Des 2026: "tampilkan yang bisa ditampilkan, sisanya tombol action → dialog detail"):
// di bentuk tabel (kolom ≥560px, varian `@table:`) keempat tabel hanya menampilkan nama lawan, Berlaku sampai, Status, dan
// Aksi; Field, Cabang (dan Alasan) disembunyikan dengan `@table:hidden` pada <th> dan <td> dan pindah ke dialog/sheet lewat
// tombol "Detail". Bentuk ringkas (ponsel, kolom sempit) tetap menampilkan semua data dan tanpa tombol Detail.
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

/** Kelas <th> kolom menurut teks judulnya (sr-only atau tombol urut). */
function head(table: string, title: string): HTMLElement {
    const found = [...byTest(table).querySelectorAll('thead th')].find(
        (element) => element.textContent?.startsWith(title) ?? false,
    );

    if (found === undefined) {
        throw new Error(`kolom "${title}" tidak ditemukan`);
    }

    return found as HTMLElement;
}

function hiddenInTableForm(element: HTMLElement): boolean {
    return element.classList.contains('@table:hidden');
}

describe('DelegationTable — kolom bentuk tabel (D-332)', () => {
    beforeEach(() => {
        render(
            <DelegationTable
                delegations={singlePage([DELEGATION])}
                onRevoke={vi.fn()}
                onDetail={onDetail}
                isFiltered={false}
            />,
        );
    });

    const onDetail = vi.fn();

    it('Field dan Cabang disembunyikan di bentuk tabel (judul dan sel); Asisten, Berlaku sampai, Status, Aksi tetap', () => {
        expect(hiddenInTableForm(head('delegation-table', 'Field'))).toBe(true);
        expect(hiddenInTableForm(head('delegation-table', 'Cabang'))).toBe(
            true,
        );
        expect(hiddenInTableForm(byTest('delegation-5-fields'))).toBe(true);
        expect(hiddenInTableForm(byTest('delegation-5-branch'))).toBe(true);
        for (const title of ['Asisten', 'Berlaku sampai', 'Status', 'Aksi']) {
            expect(hiddenInTableForm(head('delegation-table', title))).toBe(
                false,
            );
        }
        // Bentuk ringkas tetap memuat semua data di DOM.
        expect(byTest('delegation-5-fields').textContent).toContain('Keluhan');
        expect(byTest('delegation-5-branch').textContent).toBe(
            'Cabang Makassar',
        );
    });

    it('tombol Detail hanya di bentuk tabel, bernama "Lihat detail delegasi {nama}", di kiri tombol Cabut', () => {
        const detail = screen.getByRole('button', {
            name: 'Lihat detail delegasi Sari Asisten',
        });
        const revoke = screen.getByRole('button', {
            name: 'Cabut delegasi Sari Asisten',
        });

        expect(detail.textContent).toBe('Detail');
        expect(detail.getAttribute('data-test')).toBe(
            'view-delegation-detail-5',
        );
        expect(detail.classList.contains('hidden')).toBe(true);
        expect(detail.classList.contains('@table:inline-flex')).toBe(true);
        // P2 (R5): tombol outline netral (bukan ghost) agar terbaca sebagai tombol; ukuran sama dengan "Cabut".
        expect(detail.className).toContain('border-input');
        expect(detail.className).toContain('bg-card');
        expect(detail.className).toContain('h-11');
        expect(detail.className).toContain('md:h-8');
        expect(
            detail.compareDocumentPosition(revoke) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('klik Detail memanggil onDetail(id)', () => {
        fireEvent.click(byTest('view-delegation-detail-5'));

        expect(onDetail).toHaveBeenCalledWith(5);
    });
});

describe('AssistantDelegationTable — kolom bentuk tabel (D-332)', () => {
    it('kolom Aksi baru hanya di bentuk tabel; Field dan Cabang disembunyikan; Detail bernama "Lihat detail delegasi {dokter}"', () => {
        const onDetail = vi.fn();
        render(
            <AssistantDelegationTable
                delegations={singlePage([MINE])}
                onDetail={onDetail}
                isFiltered={false}
            />,
        );

        expect(hiddenInTableForm(head('delegation-table', 'Field'))).toBe(true);
        expect(hiddenInTableForm(head('delegation-table', 'Cabang'))).toBe(
            true,
        );
        const aksi = head('delegation-table', 'Aksi');
        expect(aksi.classList.contains('hidden')).toBe(true);
        expect(aksi.classList.contains('@table:table-cell')).toBe(true);

        const detail = byTest('view-delegation-detail-6');
        expect(detail.getAttribute('aria-label')).toBe(
            'Lihat detail delegasi drg. Edrizal',
        );
        expect(detail.closest('td')?.classList.contains('hidden')).toBe(true);
        expect(
            detail.closest('td')?.classList.contains('@table:table-cell'),
        ).toBe(true);

        fireEvent.click(detail);
        expect(onDetail).toHaveBeenCalledWith(6);
    });
});

describe('DelegationRequestTable — kolom bentuk tabel (D-332, A5 a)', () => {
    it('Field, Cabang, Alasan disembunyikan di bentuk tabel; Detail membuka sheet yang sama dengan nama (onOpen(id, "detail"))', () => {
        const onOpen = vi.fn();
        render(
            <DelegationRequestTable
                requests={singlePage([REQUEST])}
                onOpen={onOpen}
                isFiltered={false}
            />,
        );

        for (const title of ['Field', 'Cabang', 'Alasan']) {
            expect(
                hiddenInTableForm(head('delegation-request-table', title)),
            ).toBe(true);
        }
        for (const id of ['fields', 'branch', 'reason']) {
            expect(
                hiddenInTableForm(byTest(`delegation-request-8-${id}`)),
            ).toBe(true);
        }
        expect(byTest('delegation-request-8-reason').textContent).toContain(
            'Membantu melengkapi catatan kunjungan.',
        );

        const detail = byTest('view-delegation-request-detail-8');
        expect(detail.getAttribute('aria-label')).toBe(
            'Lihat detail permintaan Sari Asisten',
        );
        expect(detail.classList.contains('@table:inline-flex')).toBe(true);

        fireEvent.click(detail);
        expect(onOpen).toHaveBeenLastCalledWith(8, 'detail');

        fireEvent.click(byTest('view-delegation-request-8'));
        expect(onOpen).toHaveBeenLastCalledWith(8);
    });

    it('kosong tanpa kata kunci: "Belum ada permintaan delegasi."; dengan kata kunci: kalimat "cocok" lama', () => {
        const { rerender } = render(
            <DelegationRequestTable
                requests={singlePage([])}
                onOpen={vi.fn()}
                isFiltered={false}
            />,
        );

        expect(byTest('delegation-request-empty').textContent).toBe(
            'Belum ada permintaan delegasi.',
        );

        rerender(
            <DelegationRequestTable
                requests={singlePage([])}
                onOpen={vi.fn()}
                isFiltered
            />,
        );

        expect(byTest('delegation-request-empty').textContent).toBe(
            'Tidak ada permintaan yang cocok. Periksa kata kunci.',
        );
    });
});

describe('MyDelegationRequestList — kolom bentuk tabel (D-332)', () => {
    it('Field dan Cabang disembunyikan; Aksi baru dengan Detail "Lihat detail permintaan {dokter}"', () => {
        const onDetail = vi.fn();
        render(
            <MyDelegationRequestList
                requests={singlePage([REQUEST])}
                onDetail={onDetail}
            />,
        );

        expect(
            hiddenInTableForm(head('my-delegation-request-table', 'Field')),
        ).toBe(true);
        expect(
            hiddenInTableForm(head('my-delegation-request-table', 'Cabang')),
        ).toBe(true);

        const detail = byTest('view-my-delegation-request-detail-8');
        expect(detail.getAttribute('aria-label')).toBe(
            'Lihat detail permintaan drg. Edrizal',
        );

        fireEvent.click(detail);
        expect(onDetail).toHaveBeenCalledWith(8);
    });
});

// P3 (R5, keputusan orchestrator: pilihan A + pemotongan terkendali): `@table:whitespace-nowrap` pada sel dibuang karena
// membuat sisa lebar tabel <100px di 1472px; baris hanya boleh terpotong di antara tanggal dan jam, tidak di antara jam dan zona.
describe('sel "Berlaku sampai" — pemotongan baris terkendali (D-332 P3)', () => {
    it('keempat tabel: tanggal dan "jam + zona" tiap satu span @table:whitespace-nowrap; sel tidak nowrap; teks identik', () => {
        render(
            <>
                <DelegationTable
                    delegations={singlePage([DELEGATION])}
                    onRevoke={vi.fn()}
                    onDetail={vi.fn()}
                    isFiltered={false}
                />
                <AssistantDelegationTable
                    delegations={singlePage([MINE])}
                    onDetail={vi.fn()}
                    isFiltered={false}
                />
                <DelegationRequestTable
                    requests={singlePage([REQUEST])}
                    onOpen={vi.fn()}
                    isFiltered={false}
                />
                <MyDelegationRequestList
                    requests={singlePage([{ ...REQUEST, id: 9 }])}
                    onDetail={vi.fn()}
                />
            </>,
        );

        for (const id of [
            'delegation-5-valid-until',
            'delegation-6-valid-until',
            'delegation-request-8-valid-until',
            'my-delegation-request-9-valid-until',
        ]) {
            const cell = byTest(id);
            const spans = [
                ...cell.querySelectorAll('span.\\@table\\:whitespace-nowrap'),
            ];

            expect(
                cell.classList.contains('@table:whitespace-nowrap'),
                id,
            ).toBe(false);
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
