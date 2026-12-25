import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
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

import { LIST_SEARCH_DEBOUNCE_MS } from '@/components/list-search';
import { stubMatchMedia } from '@/test-support/hooks/stub-match-media';
import type { StaffPatientListItem } from '@/components/patients/patient-options';
import PatientsIndex from '@/pages/staff/patients/index';

const { get, pageProps } = vi.hoisted(() => ({
    get: vi.fn(),
    pageProps: {
        current: {} as Record<string, unknown>,
    },
}));

vi.mock('@inertiajs/react', () => ({
    router: { get },
    usePage: () => ({ props: pageProps.current, url: '/staff/patients' }),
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
    pageProps.current = {
        errors: {},
        auth: {
            user: {
                permissions: ['appointments.manage', 'patients.manage'],
                can_walk_in: true,
            },
        },
    };
});

afterEach(cleanup);

// D-255 (menggantikan D-133 butir 3 dan 5): tabel langsung tampil, paginasi di bawah (design/04-components/04-data-table.md §Paginasi), kata kunci memakai
// SearchField (`q`), kosong sesuai design/04-components/05-overlays-feedback.md §8. Jawaban orchestrator Q3: tabel kosong "Belum ada pasien.". D-288: tanpa
// teks total "{n} pasien" (rentang "1–10 dari N" di baris bawah, D-291); D-294: paginasi berupa tombol (router.get).
const SITI: StaffPatientListItem = {
    id: 7,
    name: 'Siti Aminah',
    medical_record_number: 'RM-2026-00012',
    phone: '6281234567890',
    account_user_id: null,
    relationship_to_account: null,
    relationship_label: null,
    account_name: null,
    account_phone: null,
    can_view_detail: true,
    last_visit: null,
};

function meta(total: number, lastPage = 1) {
    return {
        current_page: 1,
        per_page: 10,
        total,
        last_page: lastPage,
        from: total === 0 ? null : 1,
        to: total === 0 ? null : Math.min(total, 10),
    };
}

function renderPage(
    q: string | null,
    patients: StaffPatientListItem[],
    paginator = meta(patients.length),
    canViewClinical = true,
) {
    render(
        <PatientsIndex
            filters={{ q }}
            can_view_clinical={canViewClinical}
            patients={{
                data: patients,
                meta: paginator,
                links: { prev: null, next: '/staff/patients?page=2' },
            }}
        />,
    );
}

describe('staff/patients/index (D-255)', () => {
    it('D-288, D-291: tanpa kata kunci langsung menampilkan tabel dan kolom cari, tanpa teks total tetapi rentang di baris bawah', () => {
        renderPage(null, [SITI]);

        expect(screen.getByRole('table')).not.toBeNull();
        expect(screen.getByText('Siti Aminah')).not.toBeNull();
        expect(screen.queryByText('1 pasien')).toBeNull();
        expect(
            document
                .querySelector('[data-test="patient-table-pagination"]')
                ?.querySelector('[data-slot="pagination-range"]')?.textContent,
        ).toBe('1–1 dari 1');
        expect(screen.getByLabelText('Cari pasien')).not.toBeNull();
        expect(
            screen.queryByText(
                'Cari pasien dengan nama, nomor HP, No. RM, atau NIK.',
            ),
        ).toBeNull();
    });

    it('domains/01-auth-account/ui.md §4, AUTH-18: judul tab "Pasien", h1 "Pasien", label "Cari pasien" dan placeholder kolom cari', () => {
        renderPage(null, [SITI]);

        expect(document.querySelector('title')?.textContent).toBe('Pasien');
        expect(document.querySelector('h1')?.textContent).toBe('Pasien');
        expect(
            screen.getByLabelText('Cari pasien').getAttribute('placeholder'),
        ).toBe('Nama, nomor HP, No. RM, atau NIK');
    });

    it('D-291, D-294: lebih dari satu halaman: paginasi, rentang "1–10 dari 32" di baris bawah, tombol berikutnya memanggil router.get', () => {
        renderPage(null, [SITI], meta(32, 4));

        const nav = screen.getByRole('navigation', {
            name: 'Halaman daftar pasien',
        });

        expect(screen.getByText('1–10 dari 32')).not.toBeNull();
        expect(nav.textContent).not.toContain('dari 32');

        fireEvent.click(
            screen.getByRole('button', { name: 'Ke halaman berikutnya' }),
        );

        expect(get).toHaveBeenCalledWith(
            '/staff/patients',
            { page: '2' },
            expect.anything(),
        );
    });

    it('tidak ada pasien dan tanpa kata kunci: tabel tetap ada, "Belum ada pasien." di dalam sel (D-273)', () => {
        renderPage(null, []);

        expect(
            screen.getByText('Belum ada pasien.').closest('tbody td'),
        ).not.toBeNull();
        expect(screen.getByRole('table')).toBeTruthy();
    });

    it('kata kunci tanpa hasil: "Pasien tidak ditemukan" + tautan Daftarkan walk-in bagi yang berhak (D-133 butir 4)', () => {
        renderPage('Zulkarnain', []);

        expect(
            screen.getByText(/Pasien tidak ditemukan\. Periksa ejaan atau/),
        ).not.toBeNull();
        expect(
            screen
                .getByRole('link', { name: 'Daftarkan walk-in' })
                .getAttribute('href'),
        ).toBe('/staff/walk-in/create');
    });

    it('tombol "Daftar walk-in" di kepala halaman bagi yang berhak, tidak ada bagi yang tidak berhak', () => {
        renderPage(null, [SITI]);

        expect(
            screen
                .getByRole('link', { name: 'Daftar walk-in' })
                .getAttribute('href'),
        ).toBe('/staff/walk-in/create');

        cleanup();
        // D-266: dokter memegang kedua izin tetapi server mengirim can_walk_in = false.
        pageProps.current = {
            errors: {},
            auth: {
                user: {
                    permissions: ['appointments.manage', 'patients.manage'],
                    can_walk_in: false,
                },
            },
        };
        renderPage(null, [SITI]);

        expect(
            screen.queryByRole('link', { name: 'Daftar walk-in' }),
        ).toBeNull();
    });

    it('D-266: tanpa can_walk_in tautan kosong "Daftarkan walk-in" tidak tampil, kalimat tanpa tautan', () => {
        pageProps.current = {
            errors: {},
            auth: {
                user: {
                    permissions: ['appointments.manage', 'patients.manage'],
                    can_walk_in: false,
                },
            },
        };
        renderPage('Zulkarnain', []);

        expect(
            screen.queryByRole('link', { name: 'Daftarkan walk-in' }),
        ).toBeNull();
        expect(
            screen.getByText(
                'Pasien tidak ditemukan. Periksa ejaan kata kunci.',
            ),
        ).not.toBeNull();
    });

    it('catatan "Detail hanya tersedia…" muncul bila ada baris tanpa can_view_detail', () => {
        renderPage(null, [{ ...SITI, can_view_detail: false }]);

        expect(
            screen.getByText(
                'Detail hanya tersedia untuk pasien dari praktik Anda atau yang Anda daftarkan.',
            ),
        ).not.toBeNull();
    });

    // D-402: penerusan `minLength` halaman ke kolom cari (dulu Browser `StaffPatientIndexTest` AUTH-18 [D-133 butir 1, 2, 4],
    // D-255, D-287, D-288: satu huruf tidak dikirim). Komponennya sendiri: `search-field.test.tsx`.
    it('AUTH-18, D-287 (2): satu huruf tidak dikirim (juga dengan Enter), dua huruf dikirim', () => {
        vi.useFakeTimers();

        try {
            renderPage(null, [SITI]);
            const field = screen.getByLabelText('Cari pasien');

            fireEvent.change(field, { target: { value: 'S' } });
            act(() => {
                vi.advanceTimersByTime(LIST_SEARCH_DEBOUNCE_MS);
            });
            fireEvent.submit(screen.getByRole('search'));

            expect(get).not.toHaveBeenCalled();

            fireEvent.change(field, { target: { value: 'Si' } });
            act(() => {
                vi.advanceTimersByTime(LIST_SEARCH_DEBOUNCE_MS);
            });

            expect(get).toHaveBeenCalledTimes(1);
            expect(get.mock.calls[0][1]).toEqual({ q: 'Si' });
        } finally {
            vi.useRealTimers();
        }
    });

    it('galat q dari server tampil di bawah kolom cari', () => {
        pageProps.current = {
            ...pageProps.current,
            errors: { q: 'Ketik minimal 2 huruf.' },
        };
        renderPage('S', []);

        expect(screen.getByText('Ketik minimal 2 huruf.')).not.toBeNull();
        expect(
            screen.getByLabelText('Cari pasien').getAttribute('aria-invalid'),
        ).toBe('true');
        expect(
            screen
                .getByLabelText('Cari pasien')
                .getAttribute('aria-describedby'),
        ).toBe('patient-search-error');
    });

    it('D-265: tabel Data Table, kolom Pasien dapat diurutkan di server dan tanpa kotak pilih (D-271 (4))', () => {
        renderPage(null, [SITI]);

        fireEvent.click(screen.getByRole('button', { name: 'Urutkan Pasien' }));

        expect(get).toHaveBeenCalledWith(
            '/staff/patients',
            { sort: 'name', direction: 'asc' },
            expect.anything(),
        );
        expect(screen.queryByRole('checkbox')).toBeNull();
    });

    it('D-265, D-132: kolom Kunjungan terakhir ada hanya bagi yang boleh baca klinis dan tidak pernah dapat diurutkan', () => {
        renderPage(null, [SITI]);

        expect(
            screen.getByRole('columnheader', { name: 'Kunjungan terakhir' }),
        ).not.toBeNull();
        expect(
            screen.queryByRole('button', {
                name: 'Urutkan Kunjungan terakhir',
            }),
        ).toBeNull();

        cleanup();
        renderPage(null, [SITI], meta(1), false);

        expect(
            screen.queryByRole('columnheader', { name: 'Kunjungan terakhir' }),
        ).toBeNull();
    });
});
