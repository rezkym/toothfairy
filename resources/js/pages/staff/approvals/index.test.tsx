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

import { approvalFixture } from '@/components/appointments/approval-fixture';
import type { Approval } from '@/components/appointments/approval-options';
import { singlePage } from '@/components/paginated';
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
    get.mockReset();
    post.mockReset();
});

afterEach(cleanup);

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
        expect(post.mock.calls[0][1]).toEqual({ ids: [12, 21] });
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

        expect(post.mock.calls[0][0]).toBe('/staff/appointments/21/approve');
    });
});
