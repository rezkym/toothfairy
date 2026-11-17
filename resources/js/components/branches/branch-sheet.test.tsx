import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { BranchSheet } from '@/components/branches/branch-sheet';
import type { Branch } from '@/components/branches/branch-sheet';

vi.mock('@inertiajs/react', () => ({
    Form: ({ children }: { children: (state: object) => ReactNode }) => (
        <form>{children({ processing: false, errors: {} })}</form>
    ),
}));

const BRANCH: Branch = {
    id: 4,
    name: 'Cabang Alpha',
    address: 'Jl. Alpha 1',
    timezone: 'Asia/Jakarta',
    is_active: true,
};

beforeEach(() => {
    vi.stubGlobal('matchMedia', () => ({
        matches: false,
        addEventListener: () => {},
        removeEventListener: () => {},
    }));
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

function renderSheet(props: { limited?: boolean } = {}) {
    return render(
        <BranchSheet
            branch={BRANCH}
            open
            onOpenChange={() => {}}
            onCloseAutoFocus={() => {}}
            {...props}
        />,
    );
}

// Harapan: P2 (D-244) dan D-242 butir 3a: Admin cabang hanya mengubah NAMA dan ALAMAT; zona waktu dan status tidak menjadi
// isian (tidak terkirim) melainkan teks baca-saja dengan kalimat penjelas; Superadmin/pemegang izin non-Admin: form lengkap.
describe('BranchSheet mode terbatas (Admin cabang, P2)', () => {
    it('terbatas: hanya nama dan alamat sebagai isian; zona waktu dan status tampil sebagai teks baca-saja dengan penjelasan', () => {
        renderSheet({ limited: true });

        expect(document.querySelector('[name="name"]')).not.toBeNull();
        expect(document.querySelector('[name="address"]')).not.toBeNull();
        expect(document.querySelector('[name="timezone"]')).toBeNull();
        expect(document.querySelector('[name="is_active"]')).toBeNull();
        expect(screen.queryByLabelText(/Cabang aktif/)).toBeNull();
        expect(
            screen.getByText(
                'Zona waktu dan status cabang hanya dapat diubah Superadmin.',
            ),
        ).not.toBeNull();
        expect(screen.getByText('Asia/Jakarta')).not.toBeNull();
        expect(screen.getByText('Aktif')).not.toBeNull();
    });

    it('tidak terbatas: isian zona waktu dan status seperti sebelumnya', () => {
        renderSheet();

        expect(document.querySelector('[name="timezone"]')).not.toBeNull();
        expect(document.querySelector('[name="is_active"]')).not.toBeNull();
        expect(
            screen.queryByText(
                'Zona waktu dan status cabang hanya dapat diubah Superadmin.',
            ),
        ).toBeNull();
    });
});
