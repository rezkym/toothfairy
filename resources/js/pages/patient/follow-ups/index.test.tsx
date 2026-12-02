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

import { patientFollowUp } from '@/components/follow-ups/follow-up-fixture';
import { singlePage } from '@/components/paginated';
import FollowUpIndex from '@/pages/patient/follow-ups/index';

const { get, pageProps, pageState } = vi.hoisted(() => ({
    get: vi.fn(),
    pageProps: { current: { errors: {} } as Record<string, unknown> },
    pageState: { url: '/follow-ups' },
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
    pageState.url = '/follow-ups';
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

// D-255, jawaban orchestrator Q4/Q6: Jadwal kontrol + kolom cari (anggota, dokter, cabang; Saran kontrol tidak dicari) +
// paginasi bersama; tombol utama "Daftar ke dokter" tetap satu-satunya tombol utama (design/04). D-289: daftar = Data Table
// bergaris (`PatientFollowUpTable`, bukan daftar baris); D-287: cari otomatis (Enter langsung); D-291, D-294: rentang di baris
// bawah, paginasi.
describe('patient/follow-ups/index (D-255)', () => {
    it('D-287, D-289: kolom cari anggota/dokter/cabang mengirim q (Enter); tombol utama tetap ada', () => {
        render(
            <FollowUpIndex
                followUps={singlePage([patientFollowUp()])}
                filters={{ q: null }}
            />,
        );

        const field = screen.getByLabelText('Cari jadwal kontrol');
        expect(field.getAttribute('placeholder')).toBe(
            'Anggota keluarga, dokter, atau cabang',
        );
        expect(
            screen.getByRole('link', { name: 'Daftar ke dokter' }),
        ).not.toBeNull();

        fireEvent.change(field, { target: { value: 'Rina' } });
        fireEvent.submit(field.closest('form')!);
        expect(get).toHaveBeenCalledWith(
            '/follow-ups',
            { q: 'Rina' },
            expect.anything(),
        );
    });

    it('D-291, D-294: paginasi di bawah daftar, rentang "1–10 dari 25" di baris bawah; kosong dengan kata cari = "tidak ditemukan"', () => {
        const { unmount } = render(
            <FollowUpIndex
                followUps={{
                    data: [patientFollowUp()],
                    meta: {
                        current_page: 1,
                        per_page: 10,
                        total: 25,
                        last_page: 3,
                        from: 1,
                        to: 10,
                    },
                    links: { prev: null, next: '/follow-ups?page=2' },
                }}
                filters={{ q: null }}
            />,
        );
        expect(
            screen.getByRole('navigation', { name: 'Halaman jadwal kontrol' }),
        ).not.toBeNull();
        expect(screen.getByText('1–10 dari 25')).not.toBeNull();
        unmount();

        render(
            <FollowUpIndex followUps={singlePage([])} filters={{ q: 'Zul' }} />,
        );
        expect(
            screen.getByText(
                'Jadwal kontrol tidak ditemukan. Periksa ejaan kata kunci.',
            ),
        ).not.toBeNull();
    });
});
