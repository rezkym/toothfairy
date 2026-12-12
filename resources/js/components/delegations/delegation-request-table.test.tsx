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

import type { DelegationRequest } from '@/components/delegations/delegation-options';
import { DelegationRequestTable } from '@/components/delegations/delegation-request-table';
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

afterEach(cleanup);

beforeEach(() => {
    get.mockReset();
    pageState.url = '/staff/delegations';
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

// Harapan: domains/06-clinical-records/ui.md §2.6 baris `staff/delegations/index` (Dokter: seksi "Permintaan" — daftar baris asisten, field diminta
// (chip neutral), cabang, berlaku sampai, centang visibilitas, alasan, badge `DelegationRequestStatus`; detail di sheet),
// design/04-components/02-cards-alerts-badges.md §8.2 (pending warning), design/05-ux-writing.md §15.1 (tanggal + jam + zona cabang), kontrak item `requests` D-173, teks D-174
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
    it('header kolom Asisten, Field, Cabang, Berlaku sampai, Alasan, Status; hanya Asisten, Cabang, Berlaku sampai yang dapat diurutkan (D-265)', () => {
        render(
            <DelegationRequestTable
                isFiltered={false}
                requests={singlePage([PENDING])}
                onOpen={vi.fn()}
            />,
        );

        const headers = [
            ...byTest('delegation-request-table').querySelectorAll('thead th'),
        ].flatMap((th) => (th.textContent === '' ? [] : [th.textContent]));
        expect(headers).toEqual(
            [
                'Asisten',
                'Field',
                'Cabang',
                'Berlaku sampai',
                'Alasan',
                'Status',
            ].map((title) => expect.stringMatching(`^${title}`)),
        );
        for (const title of ['Asisten', 'Cabang', 'Berlaku sampai']) {
            expect(
                screen.getByRole('button', { name: `Urutkan ${title}` }),
            ).toBeTruthy();
        }
        for (const title of ['Field', 'Alasan', 'Status']) {
            expect(
                screen.queryByRole('button', { name: `Urutkan ${title}` }),
            ).toBeNull();
        }
    });

    it('baris berisi nama, chip field + izin tampilan, cabang, berlaku sampai zona cabang, alasan, badge Menunggu warning', () => {
        render(
            <DelegationRequestTable
                isFiltered={false}
                requests={singlePage([PENDING])}
                onOpen={vi.fn()}
            />,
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
        chips.forEach((chip) =>
            expect(chip.getAttribute('data-tone')).toBe('neutral'),
        );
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
        expect(badge?.getAttribute('data-tone')).toBe('warning');
        expect(screen.queryByRole('button', { name: /Setujui/ })).toBeNull();
    });

    it('tombol nama "Lihat permintaan {nama}" dan klik baris membuka detail lewat onOpen', () => {
        const onOpen = vi.fn();
        render(
            <DelegationRequestTable
                isFiltered={false}
                requests={singlePage([PENDING])}
                onOpen={onOpen}
            />,
        );

        fireEvent.click(
            screen.getByRole('button', {
                name: 'Lihat permintaan Sari Asisten',
            }),
        );
        fireEvent.click(byTest('delegation-request-7-branch'));

        expect(onOpen).toHaveBeenCalledTimes(2);
        expect(onOpen).toHaveBeenCalledWith(7);
    });

    it('klik judul: kunci requests_*; kata cari requests_q dan kunci daftar delegasi terbawa, requests_page dibuang', () => {
        pageState.url =
            '/staff/delegations?requests_q=Sari&requests_page=2&delegations_page=3&delegations_sort=assistant&delegations_direction=desc';
        render(
            <DelegationRequestTable
                isFiltered={false}
                requests={singlePage([PENDING])}
                onOpen={vi.fn()}
            />,
        );

        fireEvent.click(screen.getByRole('button', { name: 'Urutkan Cabang' }));

        expect(get).toHaveBeenCalledWith(
            '/staff/delegations',
            {
                requests_q: 'Sari',
                delegations_page: '3',
                delegations_sort: 'assistant',
                delegations_direction: 'desc',
                requests_sort: 'branch',
                requests_direction: 'asc',
            },
            expect.objectContaining({
                preserveState: true,
                preserveScroll: true,
            }),
        );
    });

    it('D-271 (4): tanpa kotak pilih dan tanpa ringkasan pilihan', () => {
        render(
            <DelegationRequestTable
                isFiltered={false}
                requests={singlePage([PENDING])}
                onOpen={vi.fn()}
            />,
        );

        expect(screen.queryByRole('checkbox')).toBeNull();
        expect(document.querySelector('[data-test$="-selection"]')).toBeNull();
    });

    it('sel alasan mempertahankan penyesuaian tombol "Tampilkan selengkapnya" di layar lebar', () => {
        render(
            <DelegationRequestTable
                isFiltered={false}
                requests={singlePage([PENDING])}
                onOpen={vi.fn()}
            />,
        );

        expect(byTest('delegation-request-7-reason').className).toContain(
            'md:[&_button]:h-auto md:[&_button]:py-2 md:[&_button]:whitespace-normal',
        );
    });

    it('kosong dengan kata kunci: tabel tetap ada dan kalimat "cocok" di dalam sel (D-273, D-332)', () => {
        render(
            <DelegationRequestTable
                isFiltered
                requests={singlePage([])}
                onOpen={vi.fn()}
            />,
        );

        expect(byTest('delegation-request-empty').textContent).toBe(
            'Tidak ada permintaan yang cocok. Periksa kata kunci.',
        );
        expect(
            byTest('delegation-request-empty').closest('tbody td'),
        ).not.toBeNull();
        expect(document.querySelector('table')).not.toBeNull();
    });

    it('paginasi berlabel "Halaman daftar permintaan delegasi"', () => {
        render(
            <DelegationRequestTable
                isFiltered={false}
                requests={{
                    ...singlePage([PENDING]),
                    meta: { total: 21, last_page: 2, from: 1, to: 20 },
                    links: {
                        prev: null,
                        next: '/staff/delegations?requests_page=2',
                    },
                }}
                onOpen={vi.fn()}
            />,
        );

        expect(
            screen.getByRole('navigation', {
                name: 'Halaman daftar permintaan delegasi',
            }),
        ).toBeTruthy();
    });
});
