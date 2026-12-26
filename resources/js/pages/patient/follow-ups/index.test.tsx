import {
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

import { stubMatchMedia } from '@/test-support/hooks/stub-match-media';
import { patientFollowUp } from '@/test-support/follow-ups/follow-up-fixture';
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
    stubMatchMedia();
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
// paginasi bersama; tombol utama "Daftar ke dokter" tetap satu-satunya tombol utama (design/04-components/01-buttons-forms.md §1). D-289: daftar = Data Table
// bergaris (`PatientFollowUpTable`, bukan daftar baris); D-287: cari otomatis (Enter langsung); D-291, D-294: rentang di baris
// bawah, paginasi.
describe('patient/follow-ups/index (D-255)', () => {
    // Isi halaman dibuktikan di sini, bukan di Browser [D-402]. Tanggal tetap (2036): 18 Nov = Selasa, jadi 21 Nov = Jumat.
    it('MED-07, domains/06-clinical-records/ui.md §2.7, 04-security-privacy.md §Privasi (medis) [D-189, D-190 d], D-289: judul, h1, baris tabel seluruh keluarga urut server dengan nama pasien, tanggal, dokter, cabang, saran, badge; "Daftar ke dokter" ke pendaftaran', () => {
        render(
            <FollowUpIndex
                followUps={singlePage([
                    patientFollowUp({
                        id: 21,
                        patient_name: 'Dodi Pemilik',
                        doctor_name: 'drg. Rina Wijaya',
                        due_on: '2036-11-21',
                        note: null,
                    }),
                    patientFollowUp({
                        id: 22,
                        patient_name: 'Budi Pemilik',
                        doctor_name: 'drg. Rina Wijaya',
                        due_on: '2036-12-02',
                        note: 'Kontrol tambalan gigi geraham kiri.',
                    }),
                    patientFollowUp({
                        id: 23,
                        patient_name: 'Budi Pemilik',
                        doctor_name: 'drg. Rina Wijaya',
                        due_on: null,
                        note: 'Kontrol karang gigi.',
                        status: 'cancelled',
                        status_label: 'Dibatalkan',
                    }),
                ])}
                filters={{ q: null }}
            />,
        );

        expect(document.querySelector('title')!.textContent).toBe(
            'Jadwal kontrol',
        );
        expect(document.querySelector('h1')!.textContent).toBe(
            'Jadwal kontrol',
        );
        expect(document.querySelectorAll('h1')).toHaveLength(1);

        const row = (id: number) =>
            document.querySelector<HTMLElement>(
                `[data-test="patient-follow-up-${id}"]`,
            )!;

        expect(within(row(21)).getByText('Dodi Pemilik')).not.toBeNull();
        expect(
            within(row(21)).getByText('Kontrol Jumat, 21 November 2036'),
        ).not.toBeNull();
        // D-289: dokter dan cabang dua sel terpisah.
        expect(row(21).querySelector('td:nth-child(3)')!.textContent).toBe(
            'drg. Rina Wijaya',
        );
        expect(row(21).querySelector('td:nth-child(4)')!.textContent).toBe(
            'Cabang Utama',
        );
        expect(row(21).querySelector('[data-slot="badge"]')!.textContent).toBe(
            'Terjadwal',
        );
        expect(within(row(22)).getByText('Budi Pemilik')).not.toBeNull();
        expect(
            within(row(22)).getByText('Kontrol tambalan gigi geraham kiri.'),
        ).not.toBeNull();
        expect(
            within(row(23)).getByText('Tanggal kontrol belum ditentukan'),
        ).not.toBeNull();
        expect(row(23).querySelector('[data-slot="badge"]')!.textContent).toBe(
            'Dibatalkan',
        );

        expect(
            [
                ...document.querySelectorAll<HTMLElement>(
                    '[data-test="patient-follow-ups"] tbody tr',
                ),
            ].map((tr) => tr.dataset.test),
        ).toEqual([
            'patient-follow-up-21',
            'patient-follow-up-22',
            'patient-follow-up-23',
        ]);

        const register = document.querySelector<HTMLAnchorElement>(
            '[data-test="patient-follow-ups-register"]',
        )!;
        expect(register.textContent).toBe('Daftar ke dokter');
        expect(register.getAttribute('href')).toBe('/booking');
    });

    it('design/04-components/05-overlays-feedback.md §8, domains/06-clinical-records/ui.md §2.7 [D-190 d], D-273, D-289: tanpa jadwal → "Belum ada jadwal kontrol." di satu baris tabel, tombol utama tetap', () => {
        render(
            <FollowUpIndex followUps={singlePage([])} filters={{ q: null }} />,
        );

        const list = document.querySelector<HTMLElement>(
            '[data-test="patient-follow-ups"]',
        )!;
        expect(list.textContent).toContain('Belum ada jadwal kontrol.');
        expect(list.querySelectorAll('tbody tr')).toHaveLength(1);
        expect(
            list.querySelector('tbody tr [data-slot="table-empty"]'),
        ).not.toBeNull();
        expect(
            document.querySelector('[data-test="patient-follow-ups-register"]')!
                .textContent,
        ).toBe('Daftar ke dokter');
    });

    it('domains/06-clinical-records/ui.md §2.7 (`patient/follow-ups/index`) [D-36, D-192 a/b]: tab "Kontrol" aktif (aria-current="page") di halaman Kontrol; tab "Kunjungan" tanpa aria-current menuju Riwayat', () => {
        render(
            <FollowUpIndex
                followUps={singlePage([patientFollowUp()])}
                filters={{ q: null }}
            />,
        );

        const tabs = document.querySelector<HTMLElement>(
            '[data-test="patient-history-tabs"]',
        )!;
        const current = tabs.querySelectorAll('a[aria-current="page"]');
        expect(current).toHaveLength(1);
        expect(current[0].textContent).toBe('Kontrol');

        const visits = [...tabs.querySelectorAll('a')].find(
            (tab) => tab.textContent === 'Kunjungan',
        )!;
        expect(visits.hasAttribute('aria-current')).toBe(false);
        expect(visits.getAttribute('href')).toBe('/visits');
    });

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
