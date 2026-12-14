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
import { stubMatchMedia } from '@/hooks/stub-match-media';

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

// PK-15, D-621 (domains/02-access-organization/ui.md §2.1): aksi baris "Jam buka" di tabel cabang hanya bila server mengirim
// `can_manage_opening_hours` untuk baris itu; menekannya membuka sheet jam buka lewat `onOpeningHours(id)`.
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

describe('Aksi baris "Jam buka" (D-621)', () => {
    it('tombol "Jam buka {cabang}" tampil hanya pada baris yang flag-nya true dan memanggil onOpeningHours', () => {
        const onOpeningHours = vi.fn();
        render(
            <BranchTable
                branches={singlePage([branch(1, true), branch(2, false)])}
                q={null}
                onEdit={() => {}}
                onOpeningHours={onOpeningHours}
            />,
        );

        expect(
            screen.queryByRole('button', { name: 'Jam buka Cabang 2' }),
        ).toBeNull();
        fireEvent.click(
            screen.getByRole('button', { name: 'Jam buka Cabang 1' }),
        );

        expect(onOpeningHours).toHaveBeenCalledWith(1);
        expect(
            document.querySelector('[data-test="opening-hours-branch-1"]')
                ?.textContent,
        ).toBe('Jam buka');
    });

    it('tombol Ubah tetap ada di setiap baris', () => {
        render(
            <BranchTable
                branches={singlePage([branch(1, true), branch(2, false)])}
                q={null}
                onEdit={() => {}}
                onOpeningHours={() => {}}
            />,
        );

        expect(
            screen.getByRole('button', { name: 'Ubah Cabang 1' }),
        ).not.toBeNull();
        expect(
            screen.getByRole('button', { name: 'Ubah Cabang 2' }),
        ).not.toBeNull();
    });
});
