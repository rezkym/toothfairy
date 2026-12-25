import { cleanup, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeAll,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { stubMatchMedia } from '@/test-support/hooks/stub-match-media';
import ConsentTextsIndex from '@/pages/admin/consent-texts/index';

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
    // D-285/D-289: Data Table membaca `usePage().url`.
    usePage: () => ({
        url: '/admin/consent-texts',
        props: { clinicTimezone: 'Asia/Jakarta', errors: {} },
    }),
}));

// D-331: toolbar yang membungkus tabel memakai `useIsPhone` (matchMedia); jsdom tidak menyediakannya.
beforeAll(() => {
    stubMatchMedia();
});

// Harapan: D-216 (a) + D-217 (a) "Buat versi baru" menuju versi aktif (bila tidak ada, versi terbesar); D-255 daftar berpaginasi
// server, jadi tujuan dihitung server (`new_version_target_id`) dan tidak bergantung pada baris di halaman ini. D-288: tanpa
// teks total `consent-text-count` (rentang di baris bawah, D-291).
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
    vi.unstubAllGlobals();
});

const META = {
    current_page: 1,
    per_page: 10,
    last_page: 3,
    from: 1,
    to: 1,
    total: 21,
};
const LINKS = { prev: null, next: '/admin/consent-texts?page=2' };

function renderPage(targetId: number | null, rows = [ROW]) {
    return render(
        <ConsentTextsIndex
            consentTexts={{ data: rows, meta: META, links: LINKS }}
            filters={{ q: null }}
            new_version_target_id={targetId}
            consentTypes={[]}
        />,
    );
}

const ROW = {
    id: 30,
    consent_type: 'privacy_notice',
    version: 21,
    title: 'Versi 21',
    is_active: false,
    published_at: null,
    created_at: '2026-11-10T03:00:00.000000Z',
};

describe('admin/consent-texts/index (D-255)', () => {
    it('"Buat versi baru" menuju id dari server walau baris itu tidak ada di halaman ini', () => {
        renderPage(7);

        expect(
            screen
                .getByRole('link', { name: 'Buat versi baru' })
                .getAttribute('href'),
        ).toBe('/admin/consent-texts/7');
    });

    it('tanpa tujuan dari server tombol tidak tampil', () => {
        renderPage(null);

        expect(
            screen.queryByRole('link', { name: 'Buat versi baru' }),
        ).toBeNull();
    });

    it('D-288, D-291, D-294: tabel dan paginasi dari paginator server; tanpa teks total, rentang di baris bawah', () => {
        renderPage(7);

        expect(
            document.querySelector('[data-test="consent-text-count"]'),
        ).toBeNull();
        expect(
            document
                .querySelector('[data-test="consent-text-pagination"]')
                ?.querySelector('[data-slot="pagination-range"]')?.textContent,
        ).toBe('1–1 dari 21');
        expect(screen.getByRole('table')).not.toBeNull();
        expect(
            screen.getByRole('navigation', {
                name: 'Halaman daftar versi teks persetujuan',
            }),
        ).not.toBeNull();
    });

    // Dipindah dari Browser (D-402): domains/11-admin-settings/ui.md §2 (baris admin/consent-texts/index), teks D-217 (a).
    it('judul halaman, h1, dan kalimat penjelas di atas tabel', () => {
        renderPage(7);

        expect(document.querySelector('title')?.textContent).toBe(
            'Teks persetujuan',
        );
        expect(
            screen.getByRole('heading', { level: 1, hidden: true }).textContent,
        ).toBe('Teks persetujuan');
        expect(
            screen.getByText(
                'Hanya satu versi yang aktif. Versi yang sudah tersimpan tidak dapat diubah; perubahan disimpan sebagai versi baru.',
            ),
        ).not.toBeNull();
    });

    it('tombol utama "Buat versi baru" memakai data-test new-consent-text-button', () => {
        renderPage(7);

        expect(
            document.querySelector('[data-test="new-consent-text-button"]')
                ?.textContent,
        ).toBe('Buat versi baru');
    });
});
