import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { TreatmentFilters } from '@/components/admin/treatment-filters';

const { get, pageState } = vi.hoisted(() => ({
    get: vi.fn(),
    pageState: {
        url: '/admin/treatments',
        errors: {} as Record<string, string>,
    },
}));

vi.mock('@inertiajs/react', () => ({
    router: { get },
    usePage: () => ({
        url: pageState.url,
        props: { errors: pageState.errors },
    }),
}));

// Harapan: domains/06-clinical-records/ui.md §7.1 butir 3.
const BRANCHES = [
    { id: 1, name: 'Cabang Timur' },
    { id: 2, name: 'Cabang Barat' },
];

beforeEach(() => {
    pageState.url = '/admin/treatments';
    pageState.errors = {};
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
    get.mockReset();
    vi.unstubAllGlobals();
});

function choose(option: string): void {
    fireEvent.keyDown(screen.getByRole('combobox', { name: 'Cabang' }), {
        key: 'Enter',
    });
    fireEvent.keyDown(screen.getByRole('option', { name: option }), {
        key: 'Enter',
    });
}

describe('TreatmentFilters', () => {
    it('awal: "Cabang: Semua", tanpa kolom cari dan tanpa Reset', () => {
        render(<TreatmentFilters branchId={null} branches={BRANCHES} />);

        expect(
            screen.getByRole('combobox', { name: 'Cabang' }).textContent,
        ).toBe('Cabang: Semua');
        expect(screen.queryByRole('search')).toBeNull();
        expect(screen.queryByRole('button', { name: 'Reset' })).toBeNull();
    });

    it('memilih cabang menulis branch_id', () => {
        render(<TreatmentFilters branchId={null} branches={BRANCHES} />);

        choose('Cabang Barat');

        expect(get).toHaveBeenCalledWith(
            '/admin/treatments',
            { branch_id: '2' },
            { preserveScroll: true, preserveState: true },
        );
    });

    it('kembali ke "Semua cabang" membuang branch_id', () => {
        pageState.url = '/admin/treatments?branch_id=2';
        render(<TreatmentFilters branchId={2} branches={BRANCHES} />);

        expect(
            screen.getByRole('combobox', { name: 'Cabang' }).textContent,
        ).toBe('Cabang: Cabang Barat');
        choose('Semua cabang');

        expect(get.mock.calls[0][1]).toEqual({});
    });

    it('Reset membuang branch_id', () => {
        pageState.url = '/admin/treatments?branch_id=2';
        render(<TreatmentFilters branchId={2} branches={BRANCHES} />);

        fireEvent.click(screen.getByRole('button', { name: 'Reset' }));

        expect(get.mock.calls[0][0]).toBe('/admin/treatments');
        expect(get.mock.calls[0][1]).toEqual({});
    });

    it('galat branch_id dari server tampil dan terhubung', () => {
        pageState.errors = { branch_id: 'Cabang tidak tersedia.' };
        render(<TreatmentFilters branchId={null} branches={BRANCHES} />);
        const trigger = screen.getByRole('combobox', { name: 'Cabang' });
        const describedBy = trigger.getAttribute('aria-describedby')!;

        expect(trigger.getAttribute('aria-invalid')).toBe('true');
        expect(document.getElementById(describedBy)?.textContent).toBe(
            'Cabang tidak tersedia.',
        );
    });
});
