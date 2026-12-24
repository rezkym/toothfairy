import {
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { TreatmentTable } from '@/components/admin/treatment-table';
import type { Treatment } from '@/components/admin/treatment-sheet';
import { expectEmptyTable } from '@/components/ui/empty-table-expectation';

vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn() },
    usePage: () => ({
        url: '/admin/treatments',
        props: { errors: {}, clinicTimezone: 'Asia/Jakarta' },
    }),
}));

afterEach(cleanup);

// Harapan: domains/06-clinical-records/ui.md §7.2 (lima kolom, label asal, "Semua cabang", badge, "Ubah" hanya bila boleh).
function treatment(overrides: Partial<Treatment> = {}): Treatment {
    return {
        id: 3,
        name: 'Scaling',
        origin: 'built_in',
        branch: null,
        is_active: true,
        can_rename: false,
        can_update: true,
        ...overrides,
    };
}

function renderTable(treatments: Treatment[], onEdit = vi.fn()) {
    render(
        <TreatmentTable
            treatments={treatments}
            emptyState={null}
            onEdit={onEdit}
        />,
    );
}

function row(id: number): HTMLElement {
    return document.querySelector(`[data-test="treatment-${id}"]`)!;
}

describe('TreatmentTable', () => {
    it('kepala Nama, Asal, Berlaku di, Status, dan "Aksi" hanya untuk pembaca layar; tanpa urut kolom', () => {
        renderTable([treatment()]);

        const heads = within(screen.getByRole('table'))
            .getAllByRole('columnheader')
            .map((head) => [
                head.textContent,
                head.querySelector('.sr-only') !== null,
                head.querySelector('button') !== null,
            ]);

        expect(heads).toEqual([
            ['Nama', false, false],
            ['Asal', false, false],
            ['Berlaku di', false, false],
            ['Status', false, false],
            ['Aksi', true, false],
        ]);
    });

    it.each([
        ['built_in', null, 'Bawaan', 'Semua cabang'],
        ['superadmin', null, 'Tambahan Superadmin', 'Semua cabang'],
        [
            'branch',
            { id: 1, name: 'Cabang Timur' },
            'Tambahan cabang',
            'Cabang Timur',
        ],
    ] as const)(
        'asal %s: label asal, tempat berlaku, dan awalan "Berlaku di:" untuk ponsel',
        (origin, branch, originLabel, place) => {
            renderTable([treatment({ origin, branch })]);
            const cells = [...row(3).querySelectorAll('td')].map(
                (cell) => cell.textContent,
            );

            expect(cells).toEqual([
                'Scaling',
                originLabel,
                `Berlaku di:${place}`,
                'Aktif',
                'Ubah',
            ]);
            expect(row(3).querySelectorAll('[data-slot="badge"]')).toHaveLength(
                1,
            );
        },
    );

    it('badge status lewat data-tone: aktif success, nonaktif neutral', () => {
        renderTable([
            treatment(),
            treatment({ id: 4, name: 'Veneer', is_active: false }),
        ]);
        const badge = (id: number) =>
            row(id).querySelector('[data-slot="badge"]')!;

        expect(badge(3).textContent).toBe('Aktif');
        expect(badge(3).getAttribute('data-tone')).toBe('success');
        expect(badge(4).textContent).toBe('Nonaktif');
        expect(badge(4).getAttribute('data-tone')).toBe('neutral');
    });

    it('"Ubah" bernama tindakan memanggil onEdit dengan id; tidak dirender bila can_update false', () => {
        const onEdit = vi.fn();
        renderTable(
            [
                treatment(),
                treatment({ id: 4, name: 'Veneer', can_update: false }),
            ],
            onEdit,
        );

        const button = screen.getByRole('button', { name: 'Ubah Scaling' });
        expect(button.getAttribute('data-test')).toBe('edit-treatment-3');
        fireEvent.click(button);
        expect(onEdit).toHaveBeenCalledWith(3);
        expect(row(4).querySelector('button')).toBeNull();
    });

    // ui.md §7.1: lebar kolom tombol di ponsel tetap hanya bila ada baris yang bisa diubah.
    it.each([
        [true, 'grid-cols-[minmax(0,1fr)_auto_--spacing(16)]'],
        [false, 'grid-cols-[minmax(0,1fr)_auto_auto]'],
    ])(
        'ada baris yang bisa diubah = %s: kolom tombol %s di semua baris',
        (editable, columns) => {
            renderTable([
                treatment({ can_update: false }),
                treatment({ id: 4, name: 'Veneer', can_update: editable }),
            ]);

            expect(row(3).className).toContain(columns);
            expect(row(4).className).toContain(columns);
        },
    );

    it('nama 100 karakter tanpa spasi membungkus', () => {
        const name = 'a'.repeat(100);
        renderTable([treatment({ name })]);

        expect(screen.getByText(name).className).toContain('break-words');
    });

    it('kosong: tabel dan lima judul tetap ada, satu baris berisi pesan halaman', () => {
        render(
            <TreatmentTable
                treatments={[]}
                emptyState={<p data-test="treatment-empty">Belum ada.</p>}
                onEdit={vi.fn()}
            />,
        );

        expectEmptyTable(
            screen.getByRole('table'),
            5,
            'treatment-empty',
            'Belum ada.',
        );
    });
});
