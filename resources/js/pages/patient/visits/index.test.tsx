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

import { stubMatchMedia } from '@/test-support/hooks/stub-match-media';
import { singlePage } from '@/components/paginated';
import { patientVisitListItem } from '@/test-support/visits-history/patient-visit-fixture';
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
    stubMatchMedia();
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
    // Isi halaman dibuktikan di sini, bukan di Browser [D-402]. 10 Nov 2036 = Senin, jadi 1 Okt 2036 = Rabu (40 hari sebelumnya).
    it('MED-11, domains/06-clinical-records/ui.md §2.7, design/03-layout-navigation-sidebar.md §2.1, design/03-layout-navigation-tab.md §7 [D-191 a, D-192 a/b/c/f], D-289: judul, h1, tab tautan Kunjungan aktif, chip anggota, baris tabel seluruh keluarga urut server, tanpa tombol utama; chip dan baris menaut ke saringan/detail', () => {
        pageState.url = '/visits?patient=2';
        render(
            <VisitIndex
                visits={singlePage([
                    patientVisitListItem({
                        id: 31,
                        patient_name: 'Budi Pemilik',
                        doctor_name: 'drg. Rina Wijaya',
                        started_at: '2036-11-10T03:00:00.000Z',
                    }),
                    patientVisitListItem({
                        id: 32,
                        patient_name: 'Dodi Pemilik',
                        doctor_name: 'drg. Rina Wijaya',
                        started_at: '2036-10-01T02:00:00.000Z',
                    }),
                ])}
                members={[
                    { id: 1, name: 'Budi Pemilik' },
                    { id: 2, name: 'Dodi Pemilik' },
                ]}
                filters={{ patient: 2, q: null }}
            />,
        );

        expect(document.querySelector('title')!.textContent).toBe(
            'Riwayat kunjungan',
        );
        expect(document.querySelector('h1')!.textContent).toBe(
            'Riwayat kunjungan',
        );

        const tabs = '[data-test="patient-history-tabs"]';
        expect(
            document.querySelector(`${tabs} a[aria-current="page"]`)!
                .textContent,
        ).toBe('Kunjungan');
        expect(
            document
                .querySelector(`${tabs} a:not([aria-current])`)!
                .getAttribute('href'),
        ).toBe('/follow-ups');

        const chips = [
            ...document.querySelectorAll<HTMLAnchorElement>(
                '[data-test="family-member-chips"] a',
            ),
        ];
        expect(chips.map((a) => a.textContent)).toEqual([
            'Semua',
            'Budi Pemilik',
            'Dodi Pemilik',
        ]);
        expect(chips.map((a) => a.getAttribute('href'))).toEqual([
            '/visits',
            '/visits?patient=1',
            '/visits?patient=2',
        ]);
        // Saringan ?patient=2 aktif: chip Dodi Pemilik yang aktif.
        expect(
            document.querySelector(
                '[data-test="family-member-chips"] a[aria-current="page"]',
            )!.textContent,
        ).toBe('Dodi Pemilik');

        const row = (id: number) =>
            document.querySelector<HTMLElement>(
                `[data-test="patient-visit-${id}"]`,
            )!;
        expect(row(31).textContent).toContain('Budi Pemilik');
        expect(row(31).textContent).toContain('Senin, 10 November 2036');
        // D-289: dokter dan cabang dua sel terpisah.
        expect(row(31).querySelector('td:nth-child(3)')!.textContent).toBe(
            'drg. Rina Wijaya',
        );
        expect(row(31).querySelector('td:nth-child(4)')!.textContent).toBe(
            'Cabang Utama',
        );
        expect(row(32).textContent).toContain('Dodi Pemilik');
        expect(row(32).textContent).toContain('Rabu, 1 Oktober 2036');
        expect(
            [
                ...document.querySelectorAll<HTMLElement>(
                    '[data-test="patient-visits"] tbody tr',
                ),
            ].map((tr) => tr.dataset.test),
        ).toEqual(['patient-visit-31', 'patient-visit-32']);
        expect(row(32).querySelector('a')!.getAttribute('href')).toBe(
            '/visits/32',
        );

        // Tanpa tombol utama (domains/06-clinical-records/ui.md §2.7): tombol aksi baris, kolom cari, dan paginasi tidak dihitung.
        expect(
            [
                ...document.querySelectorAll<HTMLElement>(
                    'main [data-slot="button"], [data-slot="button"]',
                ),
            ].filter(
                (button) =>
                    !button.closest('form[role="search"]') &&
                    !button.closest('tbody') &&
                    !button.closest('[data-slot="pagination"]'),
            ),
        ).toHaveLength(0);
    });

    it('design/04-components/05-overlays-feedback.md §8, domains/06-clinical-records/ui.md §2.7 [D-192 c/f], D-273, D-289: akun satu anggota tanpa kunjungan → "Belum ada riwayat kunjungan." di satu baris tabel, tanpa chip, tab tetap ada', () => {
        render(
            <VisitIndex
                visits={singlePage([])}
                members={[{ id: 1, name: 'Budi Pemilik' }]}
                filters={{ patient: null, q: null }}
            />,
        );

        const list = document.querySelector<HTMLElement>(
            '[data-test="patient-visits"]',
        )!;
        expect(list.textContent).toContain('Belum ada riwayat kunjungan.');
        expect(list.querySelectorAll('tbody tr')).toHaveLength(1);
        expect(
            list.querySelector('tbody tr [data-slot="table-empty"]'),
        ).not.toBeNull();
        expect(
            document.querySelector('[data-test="family-member-chips"]'),
        ).toBeNull();
        expect(
            document.querySelector('[data-test="patient-history-tabs"]'),
        ).not.toBeNull();
    });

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
