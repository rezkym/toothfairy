import { cleanup, fireEvent, render, screen } from '@testing-library/react';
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

import { singlePage } from '@/components/paginated';
import { patientVisitListItem } from '@/components/visits-history/patient-visit-fixture';
import VisitIndex from '@/pages/patient/visits/index';

const { get, pageProps, pageState } = vi.hoisted(() => ({
    get: vi.fn(),
    pageProps: { current: { errors: {} } as Record<string, unknown> },
    pageState: { url: '/visits' },
}));

vi.mock('@inertiajs/react', () => ({
    router: { get },
    usePage: () => ({ url: pageState.url, props: pageProps.current }),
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

// D-331: toolbar yang membungkus tabel memakai `useIsPhone` (matchMedia); jsdom tidak menyediakannya.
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
    pageProps.current = { errors: {} };
    pageState.url = '/visits';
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

// D-255, jawaban orchestrator Q4/Q5/Q6: Riwayat kunjungan + kolom cari (anggota, dokter, cabang) + paginasi bersama; filter
// anggota `?patient=` ikut terbawa saat mencari. D-289: daftar = Data Table bergaris (bukan daftar baris); D-287: cari otomatis
// (Enter langsung), kunci filter terbawa dibaca dari URL (string); D-291, D-294: rentang di baris bawah, paginasi.
const MEMBERS = [
    { id: 1, name: 'Siti Aminah' },
    { id: 2, name: 'Anak Pertama' },
];

describe('patient/visits/index (D-255)', () => {
    it('D-287, D-289: kolom cari anggota/dokter/cabang; mencari (Enter) membawa filter anggota dari URL', () => {
        pageState.url = '/visits?patient=2';
        render(
            <VisitIndex
                visits={singlePage([patientVisitListItem()])}
                members={MEMBERS}
                filters={{ patient: 2, q: null }}
            />,
        );

        const field = screen.getByLabelText('Cari riwayat kunjungan');
        expect(field.getAttribute('placeholder')).toBe(
            'Anggota keluarga, dokter, atau cabang',
        );

        fireEvent.change(field, { target: { value: 'Rina' } });
        fireEvent.submit(field.closest('form')!);
        expect(get).toHaveBeenCalledWith(
            '/visits',
            { patient: '2', q: 'Rina' },
            expect.anything(),
        );
    });

    it('D-291, D-294: lebih dari satu halaman: baris bawah dengan rentang "1–10 dari 32"; kosong dengan kata cari = "tidak ditemukan"', () => {
        const { unmount } = render(
            <VisitIndex
                visits={{
                    data: [patientVisitListItem()],
                    meta: {
                        current_page: 1,
                        per_page: 10,
                        total: 32,
                        last_page: 4,
                        from: 1,
                        to: 10,
                    },
                    links: { prev: null, next: '/visits?page=2' },
                }}
                members={MEMBERS}
                filters={{ patient: null, q: null }}
            />,
        );
        expect(
            screen.getByRole('navigation', {
                name: 'Halaman riwayat kunjungan',
            }),
        ).not.toBeNull();
        expect(screen.getByText('1–10 dari 32')).not.toBeNull();
        // Rentang di baris bawah, di luar nav paginasi (D-304).
        expect(
            document
                .querySelector('[data-test="patient-visits-pagination"]')
                ?.textContent?.includes('dari 32'),
        ).toBe(true);
        expect(
            screen
                .getByRole('navigation', { name: 'Halaman riwayat kunjungan' })
                .textContent?.includes('dari 32'),
        ).toBe(false);
        unmount();

        render(
            <VisitIndex
                visits={singlePage([])}
                members={MEMBERS}
                filters={{ patient: null, q: 'Zul' }}
            />,
        );
        expect(
            screen.getByText(
                'Riwayat kunjungan tidak ditemukan. Periksa ejaan kata kunci.',
            ),
        ).not.toBeNull();
    });
});
