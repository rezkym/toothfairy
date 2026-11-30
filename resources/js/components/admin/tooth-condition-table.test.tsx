import {
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { ToothConditionTable } from '@/components/admin/tooth-condition-table';
import type { ToothCondition } from '@/components/admin/tooth-condition-sheet';
import { expectEmptyTable } from '@/components/ui/empty-table-expectation';

// D-285 (2): daftar kondisi gigi kini Data Table tanpa cari dan tanpa paginasi; `useDataTable` membaca `usePage().url`.
vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn() },
    usePage: () => ({
        url: '/admin/tooth-conditions',
        props: { errors: {}, clinicTimezone: 'Asia/Jakarta' },
    }),
}));

afterEach(cleanup);

// Harapan: design/06 §5 baris `admin/tooth-conditions` (kolom Kode, Label, Simbol, Warna, Status, "Ubah"; "Belum diatur" bila
// simbol kosong), D-215, D-255 (daftar kecil: hanya komponen tabel bersama, tanpa paginasi/cari). D-285 (1)(2): Data Table
// tanpa paginator (tanpa bar info dan paginasi).
function condition(overrides: Partial<ToothCondition> = {}): ToothCondition {
    return {
        id: 3,
        code: 'caries',
        label: 'Karies',
        symbol: null,
        color: null,
        is_active: true,
        ...overrides,
    };
}

describe('ToothConditionTable (D-255)', () => {
    it('memakai ui/table; kepala Kode, Label, Simbol, Warna, Status, dan "Aksi" hanya untuk pembaca layar', () => {
        render(
            <ToothConditionTable
                emptyState={null}
                conditions={[condition()]}
                onEdit={vi.fn()}
            />,
        );

        const table = screen.getByRole('table');
        const heads = within(table)
            .getAllByRole('columnheader')
            .map((head) => [
                head.textContent,
                head.querySelector('.sr-only') !== null,
            ]);

        expect(table.getAttribute('data-slot')).toBe('table');
        expect(heads).toEqual([
            ['Kode', false],
            ['Label', false],
            ['Simbol', false],
            ['Warna', false],
            ['Status', false],
            ['Aksi', true],
        ]);
    });

    it('simbol kosong = "Belum diatur"; tombol "Ubah" memanggil onEdit dengan id', () => {
        const onEdit = vi.fn();

        render(
            <ToothConditionTable
                emptyState={null}
                conditions={[condition()]}
                onEdit={onEdit}
            />,
        );

        expect(screen.getAllByText('Belum diatur').length).toBeGreaterThan(0);
        fireEvent.click(screen.getByRole('button', { name: 'Ubah Karies' }));
        expect(onEdit).toHaveBeenCalledWith(3);
    });
});

describe('ToothConditionTable kosong tetap berbentuk tabel (D-273)', () => {
    it('judul enam kolom tetap ada dan satu baris isi memuat pesan halaman', () => {
        render(
            <ToothConditionTable
                conditions={[]}
                emptyState={
                    <p data-test="tooth-condition-empty">
                        Belum ada kondisi gigi.
                    </p>
                }
                onEdit={vi.fn()}
            />,
        );

        expectEmptyTable(
            screen.getByRole('table'),
            6,
            'tooth-condition-empty',
            'Belum ada kondisi gigi.',
        );
    });
});
