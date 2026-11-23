import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { AdminListSection } from '@/components/admin/admin-list-section';

const get = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({
    router: { get },
    usePage: () => ({ props: { errors: {} } }),
    Link: ({ href, children }: { href: string; children: ReactNode }) => (
        <a href={href}>{children}</a>
    ),
}));

// Harapan: D-255 (kolom cari `q`, total di atas tabel, paginasi server, state kosong), design/04 §7.1 (total di atas, rentang
// di bawah), design/04 §10 (kosong = satu kalimat), design/07 §2 (kata baku "Cari").
beforeEach(() => {
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
});

afterEach(() => {
    cleanup();
    get.mockReset();
    vi.unstubAllGlobals();
});

const META = { last_page: 1, from: 1, to: 2, total: 2 };
const LINKS = { prev: null, next: null };

function renderSection(
    overrides: Partial<Parameters<typeof AdminListSection>[0]> = {},
) {
    return render(
        <AdminListSection
            id="branch"
            noun="cabang"
            search={{
                label: 'Cari cabang',
                placeholder: 'Nama atau alamat cabang',
            }}
            url="/admin/branches"
            q={null}
            meta={META}
            links={LINKS}
            emptyText="Belum ada cabang."
            paginationLabel="Halaman daftar cabang"
            {...overrides}
        >
            {overrides.children ?? (() => <p>isi tabel</p>)}
        </AdminListSection>,
    );
}

describe('AdminListSection (D-255)', () => {
    it('menampilkan kolom cari berlabel, total di atas daftar, dan isi', () => {
        renderSection();

        const input = screen.getByLabelText('Cari cabang') as HTMLInputElement;

        expect(input.getAttribute('placeholder')).toBe(
            'Nama atau alamat cabang',
        );
        expect(input.getAttribute('maxlength')).toBe('100');
        expect(
            document.querySelector('[data-test="branch-count"]')?.textContent,
        ).toBe('2 cabang');
        expect(screen.getByText('isi tabel')).not.toBeNull();
    });

    it('cari mengirim GET ke url dengan q dan kembali ke halaman 1', () => {
        renderSection();

        fireEvent.change(screen.getByLabelText('Cari cabang'), {
            target: { value: ' melati ' },
        });
        fireEvent.submit(screen.getByRole('search'));

        expect(get).toHaveBeenCalledTimes(1);
        expect(get.mock.calls[0][0]).toBe('/admin/branches');
        expect(get.mock.calls[0][1]).toEqual({ q: 'melati' });
    });

    it('isi selalu dirender dan menerima kalimat kosong halaman: tanpa q = kalimat kosong, dengan q = kalimat tidak cocok (D-273)', () => {
        const children = (emptyState: ReactNode) => (
            <div data-test="isi">{emptyState}</div>
        );
        const { rerender } = renderSection({ children });

        expect(document.querySelector('[data-test="isi"]')).not.toBeNull();
        expect(
            document.querySelector('[data-test="branch-empty"]')?.textContent,
        ).toBe('Belum ada cabang.');

        rerender(
            <AdminListSection
                id="branch"
                noun="cabang"
                search={{ label: 'Cari cabang', placeholder: 'Nama' }}
                url="/admin/branches"
                q="zzz"
                meta={{ ...META, total: 0 }}
                links={LINKS}
                emptyText="Belum ada cabang."
                paginationLabel="Halaman daftar cabang"
            >
                {children}
            </AdminListSection>,
        );

        expect(
            document.querySelector(
                '[data-test="isi"] [data-test="branch-empty"]',
            )?.textContent,
        ).toBe('Tidak ada cabang yang cocok. Periksa kata kunci.');
    });

    it('kata kunci yang berlaku terisi di kolom cari', () => {
        renderSection({ q: 'zzz' });

        expect(
            (screen.getByLabelText('Cari cabang') as HTMLInputElement).value,
        ).toBe('zzz');
    });

    it('paginasi hanya bila lebih dari satu halaman, memakai tautan server', () => {
        const { rerender } = renderSection();

        expect(screen.queryByRole('navigation')).toBeNull();

        rerender(
            <AdminListSection
                id="branch"
                noun="cabang"
                search={{ label: 'Cari cabang', placeholder: 'Nama' }}
                url="/admin/branches"
                q={null}
                meta={{ last_page: 2, from: 1, to: 20, total: 25 }}
                links={{ prev: null, next: '/admin/branches?page=2' }}
                emptyText="Belum ada cabang."
                paginationLabel="Halaman daftar cabang"
            >
                {() => <p>isi tabel</p>}
            </AdminListSection>,
        );

        expect(
            screen.getByRole('navigation', { name: 'Halaman daftar cabang' })
                .textContent,
        ).toContain('1–20 dari 25');
        expect(
            screen
                .getByRole('link', { name: 'Berikutnya' })
                .getAttribute('href'),
        ).toBe('/admin/branches?page=2');
    });
});
