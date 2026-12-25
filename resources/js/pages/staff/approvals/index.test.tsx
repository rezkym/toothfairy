import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeAll,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { approvalFixture } from '@/test-support/appointments/approval-fixture';
import type { Approval } from '@/components/appointments/approval-options';
import { singlePage } from '@/components/paginated';
import {
    resetRecipientsHook,
    ResizeObserverStub,
} from '@/test-support/whatsapp/whatsapp-test-fixtures';
import Approvals from '@/pages/staff/approvals/index';

const { get, post } = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn() }));

vi.mock('@inertiajs/react', () => ({
    router: { get, post },
    usePage: () => ({ props: { errors: {} }, url: '/staff/approvals' }),
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
    Link: ({
        href,
        children,
        ...props
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
}));

vi.mock(
    '@/hooks/use-whatsapp-recipients',
    async () =>
        (await import('@/test-support/whatsapp/whatsapp-test-fixtures'))
            .recipientsHookMock,
);

// Sumber harapan: D-271 butir 1-3 (bilah "Setujui yang dipilih", konfirmasi, ringkasan hasil lewat toast server) dan
// jawaban orchestrator jalur H (satu bilah di atas daftar menghitung pilihan gabungan kedua tabel; setelah sukses pilihan
// di-reset dan fokus ke total di atas daftar, `approval-count`). D-288: teks total dihapus, fokus kini ke wadah daftar
// (`approval-list`).
beforeAll(() => {
    window.matchMedia ??= ((query: string) => ({
        matches: false,
        media: query,
        addEventListener: () => {},
        removeEventListener: () => {},
        addListener: () => {},
        removeListener: () => {},
        dispatchEvent: () => false,
        onchange: null,
    })) as unknown as typeof window.matchMedia;
});

beforeEach(() => {
    // Kotak centang Radix di daftar penerima dialog aksi massal (D-847) memakai ResizeObserver.
    vi.stubGlobal('ResizeObserver', ResizeObserverStub);
    get.mockReset();
    post.mockReset();
});

afterEach(() => {
    cleanup();
    resetRecipientsHook();
    vi.unstubAllGlobals();
});

function row(id: number, name: string, isPriority: boolean): Approval {
    return approvalFixture({
        id,
        is_priority: isPriority,
        patient: {
            id,
            name,
            medical_record_number: `RM-2036-${String(id).padStart(5, '0')}`,
        },
    });
}

const PAGE_ROWS = [
    row(11, 'Siti Aminah', true),
    row(12, 'Budi Santoso', true),
    row(21, 'Dewi Lestari', false),
];

function renderPage(approvals: Approval[] = PAGE_ROWS) {
    return render(
        <Approvals
            approvals={singlePage(approvals)}
            doctors={[]}
            filters={{ doctor_id: null, branch_id: null, date: null, q: null }}
        />,
    );
}

function check(name: string): void {
    fireEvent.click(screen.getByRole('checkbox', { name: `Pilih ${name}` }));
}

function bar(): HTMLElement | null {
    return document.querySelector('[data-test="selected-appointments-bar"]');
}

describe('staff/approvals aksi massal (D-271)', () => {
    it('tanpa pilihan tidak ada bilah aksi', () => {
        renderPage();

        expect(bar()).toBeNull();
    });

    it('satu bilah menghitung gabungan pilihan tabel prioritas dan tabel lainnya', () => {
        renderPage();

        check('Siti Aminah');
        check('Dewi Lestari');

        expect(
            document.querySelectorAll(
                '[data-test="selected-appointments-bar"]',
            ),
        ).toHaveLength(1);
        expect(bar()?.textContent).toContain('2 dipilih');
        expect(
            within(bar() as HTMLElement).getByRole('button', {
                name: 'Setujui yang dipilih',
            }),
        ).not.toBeNull();
    });

    it('D-331 (R4): kartu aksi massal tampil SESUDAH baris atas tabel (filter, Baris per halaman + Cari, lalu kartu, lalu tabel); bar atas tidak terpecah saat baris dicentang', () => {
        renderPage();
        check('Siti Aminah');

        const filters = document.querySelector(
            '[data-slot="data-table-filters"]',
        );
        const top = document.querySelector('[data-slot="data-table-top"]');
        const table = document.querySelector(
            '[data-test="approval-priority-table"]',
        );
        const follows = (a: Element | null, b: Element | null): boolean =>
            Boolean(
                a &&
                b &&
                a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING,
            );

        expect(bar()?.previousElementSibling).toBe(top);
        expect(follows(filters, top)).toBe(true);
        expect(follows(top, bar())).toBe(true);
        expect(follows(bar(), table)).toBe(true);
        // Baris "Baris per halaman" dan kolom cari tetap berdampingan di baris atas yang sama.
        expect(
            top?.querySelector('[data-slot="data-table-per-page"]'),
        ).not.toBeNull();
        expect(top?.querySelector('input[type="search"]')).not.toBeNull();
    });

    it('tombol membuka dialog konfirmasi bernama jumlah; "Kembali" tidak mengirim apa pun dan pilihan tetap', () => {
        renderPage();
        check('Siti Aminah');
        check('Dewi Lestari');

        fireEvent.click(
            screen.getByRole('button', { name: 'Setujui yang dipilih' }),
        );

        expect(screen.getByText('Setujui 2 pendaftaran?')).not.toBeNull();
        fireEvent.click(screen.getByRole('button', { name: 'Kembali' }));
        expect(post).not.toHaveBeenCalled();
        expect(bar()?.textContent).toContain('2 dipilih');
    });

    it('konfirmasi → POST approve-selected berisi id kedua tabel (prioritas dulu, urutan baris)', () => {
        renderPage();
        check('Dewi Lestari');
        check('Budi Santoso');
        fireEvent.click(
            screen.getByRole('button', { name: 'Setujui yang dipilih' }),
        );

        fireEvent.click(screen.getByRole('button', { name: 'Setujui' }));

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe(
            '/staff/appointments/approve-selected',
        );
        // D-856: pilihan Kirim ikut terkirim; id 12 = anggota ber-HP dengan bawaan penerima (D-847, D-848).
        expect(post.mock.calls[0][1]).toEqual({
            ids: [12, 21],
            whatsapp_send: true,
            whatsapp_excluded_ids: [],
            whatsapp_recipients: { 12: 'member_and_account' },
        });
    });

    it('D-288: sukses: pilihan di-reset di kedua tabel, bilah hilang, fokus ke wadah daftar (approval-list)', async () => {
        renderPage();
        check('Siti Aminah');
        check('Dewi Lestari');
        fireEvent.click(
            screen.getByRole('button', { name: 'Setujui yang dipilih' }),
        );
        fireEvent.click(screen.getByRole('button', { name: 'Setujui' }));

        act(() => {
            post.mock.calls[0][2].onSuccess();
            post.mock.calls[0][2].onFinish();
        });

        expect(bar()).toBeNull();
        expect(
            screen
                .getAllByRole('checkbox')
                .every((box) => box.getAttribute('aria-checked') === 'false'),
        ).toBe(true);
        await vi.waitFor(() =>
            expect(document.activeElement?.getAttribute('data-test')).toBe(
                'approval-list',
            ),
        );
    });

    it('tombol Setujui per baris tetap mengirim aksi satu-satu', () => {
        renderPage();

        fireEvent.click(
            screen.getByRole('button', {
                name: 'Setujui pendaftaran Dewi Lestari',
            }),
        );
        // D-847: Setujui satu pendaftaran lewat dialog Kirim WhatsApp lebih dulu.
        expect(post).not.toHaveBeenCalled();
        expect(
            screen.getByRole('heading', {
                name: 'Setujui pendaftaran Dewi Lestari?',
            }),
        ).not.toBeNull();
        fireEvent.click(screen.getByRole('button', { name: 'Setujui' }));

        expect(post.mock.calls[0][0]).toBe('/staff/appointments/21/approve');
        expect(post.mock.calls[0][1]).toEqual({ whatsapp_send: true });
    });

    it('P3: galat 422 selain `whatsapp_*` menutup dialog setujui dan tetap tampil di sheet (perilaku lama)', () => {
        renderPage();

        fireEvent.click(
            screen.getByRole('button', {
                name: 'Setujui pendaftaran Dewi Lestari',
            }),
        );
        fireEvent.click(screen.getByRole('button', { name: 'Setujui' }));
        act(() => {
            post.mock.calls[0][2].onError({
                status: 'Pendaftaran ini sudah diputuskan.',
            });
            post.mock.calls[0][2].onFinish();
        });

        expect(
            screen.queryByRole('heading', {
                name: 'Setujui pendaftaran Dewi Lestari?',
            }),
        ).toBeNull();
        expect(
            document.querySelector('[data-test="approval-error"]')?.textContent,
        ).toContain('Pendaftaran ini sudah diputuskan.');
    });

    it('P3: galat 422 `whatsapp_recipient` tampil di dalam dialog setujui yang tetap terbuka', () => {
        renderPage();

        fireEvent.click(
            screen.getByRole('button', {
                name: 'Setujui pendaftaran Dewi Lestari',
            }),
        );
        fireEvent.click(screen.getByRole('button', { name: 'Setujui' }));
        act(() => {
            post.mock.calls[0][2].onError({
                whatsapp_recipient:
                    'Pilih penerima pesan WhatsApp untuk Dewi Lestari.',
            });
            post.mock.calls[0][2].onFinish();
        });

        expect(
            document.querySelector('[data-test="whatsapp-send-error"]')
                ?.textContent,
        ).toBe('Pilih penerima pesan WhatsApp untuk Dewi Lestari.');
    });
});

// D-402: isi halaman dibuktikan di sini (dulu Browser `AppointmentApprovalFlowTest`, ID sumber sama). Urutan prioritas
// di server dibuktikan Feature `AppointmentApprovalIndexTest`.
describe('staff/approvals isi halaman (D-122, D-288, D-291, D-292)', () => {
    const SITI = approvalFixture({
        id: 5,
        patient: {
            id: 1,
            name: 'Siti Aminah',
            medical_record_number: 'RM-2036-00007',
        },
    });

    it('BOOK-14, D-122, D-288, D-291, D-292: judul, h1, filter berlabel di pemicu, rentang di baris bawah, kolom tabel, dan isi baris', () => {
        renderPage([SITI]);

        expect(document.querySelector('title')?.textContent).toBe(
            'Persetujuan pendaftaran',
        );
        expect(document.querySelector('h1')?.textContent).toBe(
            'Persetujuan pendaftaran',
        );

        const filter = (id: string) => document.getElementById(id);

        expect(filter('filter-doctor')?.textContent).toContain('Dokter: Semua');
        expect(filter('filter-doctor')?.getAttribute('aria-label')).toBe(
            'Dokter',
        );
        expect(filter('filter-branch')?.textContent).toContain('Cabang: Semua');
        expect(filter('filter-branch')?.getAttribute('aria-label')).toBe(
            'Cabang',
        );
        expect(filter('filter-date')?.textContent).toContain(
            'Tanggal: Semua tanggal',
        );
        expect(
            document.querySelector(
                '[data-test="approval-pagination"] [data-slot="pagination-range"]',
            )?.textContent,
        ).toBe('1–1 dari 1');

        const head = document.querySelector(
            '[data-test="approval-table"] thead',
        )?.textContent;

        for (const title of [
            'Pasien',
            'Sumber',
            'Sesi',
            'Diajukan',
            'Status',
        ]) {
            expect(head).toContain(title);
        }

        const rowText = document.querySelector(
            '[data-test="approval-5"]',
        )?.textContent;

        for (const text of [
            'Siti Aminah',
            'RM-2036-00007',
            'Online',
            '10 Nov 2036',
            '08.00–08.30 WIB',
            'drg. Heidi Mariska · Cabang Cempaka',
            '1 Nov 2036, 09.15 WIB',
        ]) {
            expect(rowText).toContain(text);
        }

        expect(
            document.querySelector(
                '[data-test="approval-5"] [data-slot="badge"]',
            )?.textContent,
        ).toBe('Menunggu Persetujuan');
        expect(
            document.querySelector('[data-test="approve-approval-5"]')
                ?.textContent,
        ).toBe('Setujui');
        expect(
            document
                .querySelector('[data-test="approve-approval-5"]')
                ?.getAttribute('aria-label'),
        ).toBe('Setujui pendaftaran Siti Aminah');
        expect(
            document
                .querySelector('[data-test="view-approval-5"]')
                ?.getAttribute('aria-label'),
        ).toBe('Lihat pendaftaran Siti Aminah');
        expect(
            document.querySelector('[data-test="approval-priority-alert"]'),
        ).toBeNull();
        expect(
            document.querySelector('[data-test="approval-other-heading"]'),
        ).toBeNull();
    });

    it('BOOK-17, D-121, D-122, D-288: grup Sesi hari ini/berjalan di atas dengan alert warning, sisanya di bawah judul Sesi lainnya', () => {
        renderPage([
            row(21, 'Budi Santoso', false),
            row(11, 'Siti Aminah', true),
        ]);

        const alert = document.querySelector(
            '[data-test="approval-priority-alert"]',
        );
        const other = document.querySelector(
            '[data-test="approval-other-heading"]',
        );

        expect(alert?.textContent).toContain('Sesi hari ini/berjalan');
        expect(alert?.textContent).toContain(
            '1 pendaftaran menunggu untuk sesi hari ini atau yang sedang berjalan. Setujui atau tolak sebelum sesi berakhir.',
        );
        expect(alert?.getAttribute('role')).toBe('status');
        expect(alert?.getAttribute('data-variant')).toBe('warning');
        expect(other?.textContent).toBe('Sesi lainnya');
        expect(
            document.querySelector(
                '[data-test="approval-pagination"] [data-slot="pagination-range"]',
            )?.textContent,
        ).toBe('1–2 dari 2');

        const rows = (table: string) =>
            [
                ...document.querySelectorAll(`[data-test="${table}"] tbody tr`),
            ].map((tr) => tr.getAttribute('data-test'));

        expect(rows('approval-priority-table')).toEqual(['approval-11']);
        expect(rows('approval-table')).toEqual(['approval-21']);
        expect(
            (alert?.compareDocumentPosition(other as Element) ?? 0) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('D-121, D-122, D-286, D-294, design/04-components/04-data-table.md §Paginasi: rentang 10 per halaman, paginasi membuka halaman berikut dan terakhir', () => {
        const rows = Array.from({ length: 10 }, (_, index) =>
            row(100 + index, `Pasien ${index + 1}`, false),
        );

        render(
            <Approvals
                approvals={{
                    data: rows,
                    meta: {
                        current_page: 1,
                        per_page: 10,
                        total: 21,
                        last_page: 3,
                        from: 1,
                        to: 10,
                    },
                    links: { prev: null, next: '/staff/approvals?page=2' },
                }}
                doctors={[]}
                filters={{
                    doctor_id: null,
                    branch_id: null,
                    date: null,
                    q: null,
                }}
            />,
        );

        const pagination = document.querySelector(
            '[data-test="approval-pagination"]',
        ) as HTMLElement;

        expect(
            pagination.querySelector('[data-slot="pagination-range"]')
                ?.textContent,
        ).toBe('1–10 dari 21');
        expect(
            document.querySelectorAll('[data-test="approval-table"] tbody tr'),
        ).toHaveLength(10);
        expect(
            pagination
                .querySelector('button[aria-label="Ke halaman sebelumnya"]')
                ?.hasAttribute('disabled'),
        ).toBe(true);
        expect(pagination.textContent).toContain('Halaman 1 dari 3');

        fireEvent.click(
            within(pagination).getByRole('button', {
                name: 'Ke halaman berikutnya',
            }),
        );

        expect(get).toHaveBeenLastCalledWith(
            '/staff/approvals',
            { page: '2' },
            expect.anything(),
        );

        fireEvent.click(
            within(pagination).getByRole('button', {
                name: 'Ke halaman terakhir',
            }),
        );

        expect(get).toHaveBeenLastCalledWith(
            '/staff/approvals',
            { page: '3' },
            expect.anything(),
        );
    });

    it('BOOK-14, D-122, D-288, D-290: state kosong persis di dalam tabel, rentang "0 dari 0", paginasi tetap tampil', () => {
        renderPage([]);

        const empty = document.querySelector('[data-test="approval-empty"]');

        expect(empty?.textContent).toBe(
            'Tidak ada pendaftaran yang menunggu persetujuan.',
        );
        expect(
            document.querySelector(
                '[data-test="approval-table"] tbody tr [data-test="approval-empty"]',
            ),
        ).not.toBeNull();
        expect(
            document.querySelector(
                '[data-test="approval-pagination"] [data-slot="pagination-range"]',
            )?.textContent,
        ).toBe('0 dari 0');
        expect(
            document.querySelector('[data-test="approval-priority-alert"]'),
        ).toBeNull();
        expect(
            document
                .querySelector(
                    '[data-test="approval-pagination"] button[aria-label="Ke halaman berikutnya"]',
                )
                ?.hasAttribute('disabled'),
        ).toBe(true);
    });
});
