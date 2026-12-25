import {
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import { afterEach, beforeAll, describe, expect, it, vi } from 'vite-plus/test';

import { stubMatchMedia } from '@/test-support/hooks/stub-match-media';
import { DoctorTable } from '@/components/doctors/doctor-table';
import type { Doctor } from '@/components/doctors/doctor-table';
import { singlePage } from '@/components/paginated';
import { expectEmptyTable } from '@/test-support/ui/empty-table-expectation';

// D-285/D-289: Data Table lewat `AdminListSection` membaca `usePage()` (`url`, `errors`) dan memakai `router.get`.
vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn() },
    usePage: () => ({
        url: '/admin/doctors',
        props: { errors: {}, clinicTimezone: 'Asia/Jakarta' },
    }),
}));

// D-331: toolbar yang membungkus tabel memakai `useIsPhone` (matchMedia); jsdom tidak menyediakannya.
beforeAll(() => {
    stubMatchMedia();
});

afterEach(cleanup);

// Harapan: domains/02-access-organization/ui.md §2.2 baris `admin/doctors` (kolom Nama (nama tampil + nama akun), Cabang (chip), Toleransi keterlambatan,
// Asisten, Status, sr-only "Aksi"; ponsel = daftar tiga baris), D-79, D-231, D-244 P6 ("(nonaktif)" pada chip praktik nonaktif),
// D-255 (Table bersama). D-285: props `doctors: Paginated` + `q`; kalimat kosong D-79 milik `AdminListSection`.
function doctor(overrides: Partial<Doctor> = {}): Doctor {
    return {
        id: 9,
        name: 'Lintas Akun',
        display_name: 'drg. Lintas',
        branches: [
            { id: 1, name: 'Cabang Alpha', practice_active: true },
            { id: 2, name: 'Cabang Beta', practice_active: false },
        ],
        late_after_minutes: 15,
        assistants_count: 3,
        is_active: true,
        ...overrides,
    };
}

function renderTable(
    overrides: Partial<Parameters<typeof DoctorTable>[0]> = {},
) {
    return render(
        <DoctorTable
            q={null}
            doctors={singlePage([doctor()])}
            canManageAll
            canSeeInvites={false}
            onEditBranches={vi.fn()}
            onToggleStatus={vi.fn()}
            onPractice={vi.fn()}
            onInvites={vi.fn()}
            {...overrides}
        />,
    );
}

describe('DoctorTable (D-255)', () => {
    it('memakai ui/table; kepala Nama, Cabang, Toleransi keterlambatan, Asisten, Status, dan "Aksi" hanya untuk pembaca layar', () => {
        renderTable();

        const table = screen.getByRole('table');
        const heads = within(table)
            .getAllByRole('columnheader')
            .map((head) => [
                head.textContent,
                head.querySelector('.sr-only') !== null,
            ]);

        expect(table.getAttribute('data-slot')).toBe('table');
        expect(heads).toEqual([
            ['Nama', false],
            ['Cabang', false],
            ['Toleransi keterlambatan', false],
            ['Asisten', false],
            ['Status', false],
            ['Aksi', true],
        ]);
    });

    it('baris: nama tampil + nama akun, chip cabang (praktik nonaktif bertanda), toleransi, jumlah asisten, status', () => {
        renderTable();

        const row = document.querySelector<HTMLElement>(
            '[data-test="doctor-9"]',
        );

        expect(row?.textContent).toContain('drg. Lintas');
        expect(row?.textContent).toContain('Lintas Akun');
        expect(row?.textContent).toContain('Cabang Alpha');
        expect(row?.textContent).toContain('Cabang Beta (nonaktif)');
        expect(row?.textContent).toContain('15 menit');
        expect(row?.textContent).toContain('Aktif');
    });

    it('toleransi kosong = "Belum diatur"; tanpa cabang = "—"', () => {
        renderTable({
            doctors: singlePage([
                doctor({ late_after_minutes: null, branches: [] }),
            ]),
        });

        const row = document.querySelector<HTMLElement>(
            '[data-test="doctor-9"]',
        );

        expect(row?.textContent).toContain('Belum diatur');
        expect(
            document.querySelector('[data-test="doctor-9-branches"]')
                ?.textContent,
        ).toBe('—');
    });

    it('SCHED-02, D-79 (dipindah dari Browser, D-402): satu chip per cabang dan jumlah asisten tampil per baris', () => {
        renderTable({
            doctors: singlePage([
                doctor({ assistants_count: 1 }),
                doctor({
                    id: 10,
                    name: 'Akun Dua',
                    display_name: 'drg. Dua',
                    branches: [],
                    assistants_count: 0,
                }),
            ]),
        });

        expect(
            document.querySelectorAll(
                '[data-test="doctor-9-branches"] [data-slot="badge"]',
            ).length,
        ).toBe(2);
        expect(
            document.querySelector('[data-test="doctor-9-assistants"]')
                ?.textContent,
        ).toContain('1');
        expect(
            document.querySelector('[data-test="doctor-10-assistants"]')
                ?.textContent,
        ).toContain('0');
    });

    it('OPS-07, D-229, D-231 a/c (dipindah dari Browser, D-402): dokter nonaktif tetap tampil berbadge Nonaktif; satu tombol menu bernama per baris', () => {
        renderTable({
            doctors: singlePage([
                doctor(),
                doctor({
                    id: 10,
                    name: 'Akun Mati',
                    display_name: 'drg. Mati',
                    is_active: false,
                }),
            ]),
        });

        expect(
            document.querySelector(
                '[data-test="doctor-9-status"] [data-slot="badge"]',
            )?.textContent,
        ).toBe('Aktif');
        expect(
            document.querySelector(
                '[data-test="doctor-10-status"] [data-slot="badge"]',
            )?.textContent,
        ).toBe('Nonaktif');
        expect(
            document.querySelector('[data-test="doctor-10"]')?.textContent,
        ).toContain('drg. Mati');
        expect(
            document
                .querySelector('[data-test="doctor-9-menu"]')
                ?.getAttribute('aria-label'),
        ).toBe('Menu drg. Lintas');
        expect(
            document.querySelectorAll('[data-test="doctor-9"] button').length,
        ).toBe(1);
    });

    it('menu baris Admin cabang: "Nonaktifkan di {cabang}" memanggil onPractice dengan sasaran cabang itu', () => {
        const onPractice = vi.fn();

        renderTable({ canManageAll: false, onPractice });
        fireEvent.keyDown(
            screen.getByRole('button', { name: 'Menu drg. Lintas' }),
            {
                key: 'Enter',
            },
        );
        fireEvent.click(
            screen.getByRole('menuitem', {
                name: 'Nonaktifkan di Cabang Alpha',
            }),
        );

        expect(onPractice).toHaveBeenCalledWith({
            doctorId: 9,
            doctorName: 'drg. Lintas',
            branchId: 1,
            branchName: 'Cabang Alpha',
            active: true,
        });
    });
});

describe('DoctorTable kosong tetap berbentuk tabel (D-273)', () => {
    it('judul enam kolom tetap ada dan satu baris isi memuat pesan halaman', () => {
        renderTable({
            doctors: singlePage([]),
        });

        expectEmptyTable(
            screen.getByRole('table'),
            6,
            'doctor-empty',
            'Belum ada dokter. Tambah dokter agar pasien bisa mendaftar ke jadwalnya.',
        );
    });
});
