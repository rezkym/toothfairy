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

afterEach(cleanup);

// Harapan: design/06 §5 baris `admin/tooth-conditions` (kolom Kode, Label, Simbol, Warna, Status, "Ubah"; "Belum diatur" bila
// simbol kosong), D-215, D-255 (daftar kecil: hanya komponen tabel bersama, tanpa paginasi/cari).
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
            <ToothConditionTable conditions={[condition()]} onEdit={vi.fn()} />,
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
            <ToothConditionTable conditions={[condition()]} onEdit={onEdit} />,
        );

        expect(screen.getAllByText('Belum diatur').length).toBeGreaterThan(0);
        fireEvent.click(screen.getByRole('button', { name: 'Ubah Karies' }));
        expect(onEdit).toHaveBeenCalledWith(3);
    });
});
