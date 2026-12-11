import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { DataTableFilterSelect } from '@/components/data-table/data-table-filter-select';

vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn() },
    usePage: () => ({ url: '/staff/approvals' }),
}));

const OPTIONS = [
    { value: '3', label: 'drg. Rina' },
    { value: '4', label: 'drg. Budi' },
];

function renderFilter(
    props: Partial<Parameters<typeof DataTableFilterSelect>[0]> = {},
) {
    const onChange = vi.fn();

    render(
        <DataTableFilterSelect
            id="filter-doctor"
            label="Dokter"
            allLabel="Semua dokter"
            value={null}
            options={OPTIONS}
            onChange={onChange}
            data-test="approval-filter-doctor"
            {...props}
        />,
    );

    return { onChange, trigger: screen.getByRole('combobox') };
}

afterEach(() => {
    cleanup();
});

// Harapan: D-291 (2) dan design/04-components/04-data-table.md §Filter pilihan: label di dalam pemicu "{label}: {nilai}" ("Dokter: Semua"), nama aksesibel =
// `aria-label` = label, daftar pilihan "Semua dokter" lebih dulu, tanpa `Label` terlihat, galat server di bawah pemicu.
describe('DataTableFilterSelect (D-291 (2), design/04-components/04-data-table.md §Filter pilihan)', () => {
    it('tanpa nilai: pemicu "Dokter: Semua"; nama aksesibel "Dokter"; id dan data-test pada pemicu', () => {
        const { trigger } = renderFilter();

        expect(trigger.textContent).toBe('Dokter: Semua');
        expect(trigger.getAttribute('aria-label')).toBe('Dokter');
        expect(screen.getByRole('combobox', { name: 'Dokter' })).toBe(trigger);
        expect(trigger.id).toBe('filter-doctor');
        expect(trigger.getAttribute('data-test')).toBe(
            'approval-filter-doctor',
        );
    });

    it('dengan nilai: pemicu "Dokter: drg. Rina"', () => {
        const { trigger } = renderFilter({ value: '3' });

        expect(trigger.textContent).toBe('Dokter: drg. Rina');
    });

    it('nilai di luar pilihan jatuh ke "Dokter: Semua"', () => {
        const { trigger } = renderFilter({ value: '99' });

        expect(trigger.textContent).toBe('Dokter: Semua');
    });

    it('tanpa <label> terlihat di atas kontrol', () => {
        renderFilter();

        expect(document.querySelector('label')).toBeNull();
    });

    it('daftar pilihan dimulai "Semua dokter" lalu pilihan; memilih pilihan memanggil onChange(nilai)', () => {
        const { onChange, trigger } = renderFilter();

        fireEvent.keyDown(trigger, { key: 'Enter' });

        expect(
            screen.getAllByRole('option').map((option) => option.textContent),
        ).toEqual(['Semua dokter', 'drg. Rina', 'drg. Budi']);

        fireEvent.keyDown(screen.getByRole('option', { name: 'drg. Budi' }), {
            key: 'Enter',
        });

        expect(onChange).toHaveBeenCalledWith('4');
    });

    it('memilih "Semua dokter" memanggil onChange(null) (parameter dibuang)', () => {
        const { onChange, trigger } = renderFilter({ value: '3' });

        fireEvent.keyDown(trigger, { key: 'Enter' });
        fireEvent.keyDown(
            screen.getByRole('option', { name: 'Semua dokter' }),
            { key: 'Enter' },
        );

        expect(onChange).toHaveBeenCalledWith(null);
    });

    it('galat server tampil di bawah pemicu, terhubung aria-invalid dan aria-describedby', () => {
        const { trigger } = renderFilter({
            error: 'Dokter tidak ditemukan.',
        });

        const message = screen.getByText('Dokter tidak ditemukan.');

        expect(trigger.getAttribute('aria-invalid')).toBe('true');
        expect(trigger.getAttribute('aria-describedby')).toBe(
            'filter-doctor-error',
        );
        expect(message.closest('p')?.id).toBe('filter-doctor-error');
    });

    it('tanpa galat: tidak ada aria-invalid dan aria-describedby', () => {
        const { trigger } = renderFilter();

        expect(trigger.getAttribute('aria-invalid')).toBeNull();
        expect(trigger.getAttribute('aria-describedby')).toBeNull();
    });

    it('ukuran: teks 16px, tinggi 44px di ponsel dan 40px mulai 768px, min-w-0 md:w-auto md:max-w-72', () => {
        const { trigger } = renderFilter();

        expect(trigger.className).toContain('data-[size=default]:h-11');
        expect(trigger.className).toContain('md:data-[size=default]:h-10');
        expect(trigger.className).toContain('text-base');
        expect(trigger.className).toContain('min-w-0');
        expect(trigger.className).toContain('md:w-auto');
        expect(trigger.className).toContain('md:max-w-72');
    });
});
