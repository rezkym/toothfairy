import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeAll,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { BranchTable } from '@/components/branches/branch-table';
import type { Branch } from '@/components/branches/branch-sheet';
import { singlePage } from '@/components/paginated';
import { stubMatchMedia } from '@/test-support/hooks/stub-match-media';

vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn() },
    usePage: () => ({
        url: '/admin/branches',
        props: { errors: {}, clinicTimezone: 'Asia/Jakarta' },
    }),
}));

beforeAll(() => {
    stubMatchMedia();
});

// PK-15, D-621 (domains/02-access-organization/ui.md §2.1): butir "Jam buka" di menu titik tiga baris tabel cabang hanya bila server mengirim
// `can_manage_opening_hours` untuk baris itu; memilihnya membuka sheet jam buka lewat `onOpeningHours(id)`.
beforeEach(() => {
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

function branch(id: number, canManage: boolean): Branch {
    return {
        id,
        name: `Cabang ${id}`,
        address: null,
        contact_phone: null,
        timezone: 'Asia/Jakarta',
        is_active: true,
        can_manage_opening_hours: canManage,
    };
}

function openMenu(name: string) {
    fireEvent.keyDown(screen.getByRole('button', { name }), { key: 'Enter' });
}

describe('Butir "Jam buka" di menu baris (D-621)', () => {
    it('butir "Jam buka" pada baris yang flag-nya true memanggil onOpeningHours', () => {
        const onOpeningHours = vi.fn();
        render(
            <BranchTable
                branches={singlePage([branch(1, true), branch(2, false)])}
                q={null}
                onEdit={() => {}}
                onOpeningHours={onOpeningHours}
            />,
        );

        openMenu('Menu Cabang 1');
        fireEvent.click(screen.getByRole('menuitem', { name: 'Jam buka' }));

        expect(onOpeningHours).toHaveBeenCalledWith(1);
    });

    it('butir "Ubah" ada di menu setiap baris', () => {
        render(
            <BranchTable
                branches={singlePage([branch(1, true), branch(2, false)])}
                q={null}
                onEdit={() => {}}
                onOpeningHours={() => {}}
            />,
        );

        openMenu('Menu Cabang 1');
        expect(screen.getByRole('menuitem', { name: 'Ubah' })).not.toBeNull();
    });

    it('baris tanpa hak jam buka hanya punya butir "Ubah"', () => {
        render(
            <BranchTable
                branches={singlePage([branch(2, false)])}
                q={null}
                onEdit={() => {}}
                onOpeningHours={() => {}}
            />,
        );

        openMenu('Menu Cabang 2');
        expect(
            screen.getAllByRole('menuitem').map((item) => item.textContent),
        ).toEqual(['Ubah']);
    });
});
