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

import { patientFollowUp } from '@/components/follow-ups/follow-up-fixture';
import { singlePage } from '@/components/paginated';
import FollowUpIndex from '@/pages/patient/follow-ups/index';

const { get, pageProps } = vi.hoisted(() => ({
    get: vi.fn(),
    pageProps: { current: { errors: {} } as Record<string, unknown> },
}));

vi.mock('@inertiajs/react', () => ({
    router: { get },
    usePage: () => ({ props: pageProps.current }),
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

beforeEach(() => {
    get.mockReset();
    pageProps.current = { errors: {} };
});

afterEach(cleanup);

// D-255, jawaban orchestrator Q4/Q6: Jadwal kontrol = daftar baris + kolom cari (anggota, dokter, cabang; Saran kontrol tidak
// dicari) + paginasi bersama; tombol utama "Daftar ke dokter" tetap satu-satunya tombol utama (design/04).
describe('patient/follow-ups/index (D-255)', () => {
    it('kolom cari anggota/dokter/cabang mengirim q; tombol utama tetap ada', () => {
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

    it('paginasi di bawah daftar; kosong dengan kata cari = "tidak ditemukan"', () => {
        const { unmount } = render(
            <FollowUpIndex
                followUps={{
                    data: [patientFollowUp()],
                    meta: { total: 25, last_page: 2, from: 1, to: 20 },
                    links: { prev: null, next: '/follow-ups?page=2' },
                }}
                filters={{ q: null }}
            />,
        );
        expect(
            screen.getByRole('navigation', { name: 'Halaman jadwal kontrol' }),
        ).not.toBeNull();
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
