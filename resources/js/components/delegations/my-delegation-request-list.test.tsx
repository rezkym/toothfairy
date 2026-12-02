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
import { MyDelegationRequestList } from '@/components/delegations/my-delegation-request-list';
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
    it('header kolom Dokter, Field, Cabang, Berlaku sampai, Status; hanya Dokter, Cabang, Berlaku sampai yang dapat diurutkan (D-265)', () => {
        render(
            <MyDelegationRequestList
                onDetail={vi.fn()}
                requests={singlePage(REQUESTS)}
            />,
        );

        expect(
            [
                ...byTest('my-delegation-request-table').querySelectorAll(
                    'thead th',
                ),
            ].flatMap((th) => (th.textContent === '' ? [] : [th.textContent])),
        ).toEqual(
            [
                'Dokter',
                'Field',
                'Cabang',
                'Berlaku sampai',
                'Status',
                'Aksi',
            ].map((title) => expect.stringMatching(`^${title}`)),
        );
        for (const title of ['Dokter', 'Cabang', 'Berlaku sampai']) {
            expect(
                screen.getByRole('button', { name: `Urutkan ${title}` }),
            ).toBeTruthy();
        }
        for (const title of ['Field', 'Status']) {
            expect(
                screen.queryByRole('button', { name: `Urutkan ${title}` }),
            ).toBeNull();
        }
    });

    it('baris: dokter, chip field, cabang, berlaku sampai zona cabang, badge tone sesuai status', () => {
        render(
            <MyDelegationRequestList
                onDetail={vi.fn()}
                requests={singlePage(REQUESTS)}
            />,
        );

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
        render(
            <MyDelegationRequestList
                onDetail={vi.fn()}
                requests={singlePage(REQUESTS)}
            />,
        );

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
        render(
            <MyDelegationRequestList
                onDetail={vi.fn()}
                requests={singlePage([])}
            />,
        );

        expect(byTest('my-delegation-request-empty').textContent).toBe(
            'Belum ada permintaan delegasi.',
        );
    });

    it('klik judul: kunci my_requests_*; q dan kunci delegasi saya terbawa, my_requests_page dibuang', () => {
        pageState.url =
            '/staff/delegations?q=Rina&my_requests_page=2&my_delegations_page=3&my_delegations_sort=doctor&my_delegations_direction=desc';
        render(
            <MyDelegationRequestList
                onDetail={vi.fn()}
                requests={singlePage(REQUESTS)}
            />,
        );

        fireEvent.click(
            screen.getByRole('button', { name: 'Urutkan Berlaku sampai' }),
        );

        expect(get).toHaveBeenCalledWith(
            '/staff/delegations',
            {
                q: 'Rina',
                my_delegations_page: '3',
                my_delegations_sort: 'doctor',
                my_delegations_direction: 'desc',
                my_requests_sort: 'valid_until',
                my_requests_direction: 'asc',
            },
            expect.objectContaining({
                preserveState: true,
                preserveScroll: true,
            }),
        );
    });

    it('D-271 (4): tanpa kotak pilih dan tanpa ringkasan pilihan', () => {
        render(
            <MyDelegationRequestList
                onDetail={vi.fn()}
                requests={singlePage(REQUESTS)}
            />,
        );

        expect(screen.queryByRole('checkbox')).toBeNull();
        expect(document.querySelector('[data-test$="-selection"]')).toBeNull();
    });

    it('paginasi berlabel "Halaman daftar permintaan saya"', () => {
        render(
            <MyDelegationRequestList
                onDetail={vi.fn()}
                requests={{
                    ...singlePage(REQUESTS),
                    meta: { total: 21, last_page: 2, from: 1, to: 20 },
                    links: {
                        prev: null,
                        next: '/staff/delegations?my_requests_page=2',
                    },
                }}
            />,
        );

        expect(
            screen.getByRole('navigation', {
                name: 'Halaman daftar permintaan saya',
            }),
        ).toBeTruthy();
    });
});
