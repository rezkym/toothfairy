import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, beforeAll, describe, expect, it, vi } from 'vite-plus/test';

import { stubMatchMedia } from '@/test-support/hooks/stub-match-media';
import ToothConditions from '@/pages/admin/tooth-conditions';

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
    router: { get: vi.fn() },
    usePage: () => ({
        url: '/admin/tooth-conditions',
        props: { errors: {}, clinicTimezone: 'Asia/Jakarta' },
    }),
}));

beforeAll(() => {
    stubMatchMedia();
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
});

afterEach(cleanup);

// Dipindah dari Browser (D-402): ODONTO-02, D-215 — judul halaman, h1 (≥1024px, D-46), tombol utama "Tambah kondisi", dan
// kalimat state kosong (design/04-components/05-overlays-feedback.md §8) dengan tombol utama tetap ada.
describe('admin/tooth-conditions (ODONTO-02, D-215)', () => {
    it('judul halaman, h1, dan tombol utama "Tambah kondisi"', () => {
        render(<ToothConditions toothConditions={[]} />);

        expect(document.querySelector('title')?.textContent).toBe(
            'Kondisi gigi',
        );
        expect(document.querySelector('h1')?.textContent).toBe('Kondisi gigi');
        expect(
            document.querySelector('[data-test="add-tooth-condition-button"]')
                ?.textContent,
        ).toBe('Tambah kondisi');
    });

    it('design/04-components/05-overlays-feedback.md §8: daftar kosong menampilkan kalimat state kosong dan tombol utama tetap ada', () => {
        render(<ToothConditions toothConditions={[]} />);

        expect(
            screen.getByText(
                'Belum ada kondisi gigi. Tambah kondisi agar dokter bisa mengisi odontogram.',
            ),
        ).not.toBeNull();
        expect(
            document.querySelector('[data-test="add-tooth-condition-button"]'),
        ).not.toBeNull();
    });

    it('ada kondisi: kalimat state kosong tidak tampil', () => {
        render(
            <ToothConditions
                toothConditions={[
                    {
                        id: 1,
                        code: 'caries',
                        label: 'Karies',
                        symbol: null,
                        color: null,
                        is_active: true,
                    },
                ]}
            />,
        );

        expect(screen.queryByText(/Belum ada kondisi gigi\./)).toBeNull();
    });
});
