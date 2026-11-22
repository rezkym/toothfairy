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

import { singlePage } from '@/components/paginated';
import { patientVisitListItem } from '@/components/visits-history/patient-visit-fixture';
import VisitIndex from '@/pages/patient/visits/index';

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

// D-255, jawaban orchestrator Q4/Q5/Q6: Riwayat kunjungan = daftar baris (design/04 §7.2) + kolom cari (anggota, dokter, cabang)
// + paginasi bersama; filter anggota `?patient=` ikut terbawa saat mencari.
const MEMBERS = [
    { id: 1, name: 'Siti Aminah' },
    { id: 2, name: 'Anak Pertama' },
];

describe('patient/visits/index (D-255)', () => {
    it('kolom cari anggota/dokter/cabang; mencari membawa filter anggota', () => {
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
            { patient: 2, q: 'Rina' },
            expect.anything(),
        );
    });

    it('lebih dari satu halaman: paginasi; kosong dengan kata cari = "tidak ditemukan"', () => {
        const { unmount } = render(
            <VisitIndex
                visits={{
                    data: [patientVisitListItem()],
                    meta: { total: 32, last_page: 2, from: 1, to: 20 },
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
        expect(screen.getByText('1–20 dari 32')).not.toBeNull();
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
