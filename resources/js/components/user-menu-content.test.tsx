import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import {
    DropdownMenu,
    DropdownMenuContent,
} from '@/components/ui/dropdown-menu';
import { UserMenuContent } from '@/components/user-menu-content';
import type { User } from '@/types';

const mocks = vi.hoisted(() => ({ component: 'dashboard' }));

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        url: '/dashboard',
        component: mocks.component,
        props: {},
    }),
    router: { flushAll: vi.fn() },
    Link: ({
        href,
        children,
        prefetch: _prefetch,
        as: _as,
        ...props
    }: {
        href: string | { url: string };
        children: ReactNode;
        prefetch?: boolean;
        as?: string;
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
}));

afterEach(() => {
    cleanup();
    mocks.component = 'dashboard';
});

const user = {
    id: 1,
    name: 'Rina Asisten',
    roles: ['assistant'],
    permissions: [],
} as unknown as User;

function renderMenu(props: { showSettings?: boolean } = {}) {
    return render(
        <DropdownMenu open>
            <DropdownMenuContent>
                <UserMenuContent user={user} {...props} />
            </DropdownMenuContent>
        </DropdownMenu>,
    );
}

// design/03-layout-navigation.md §2.2 menu user + §8, D-94 A3: saat onboarding "Pengaturan akun" disembunyikan, "Keluar" tetap.
describe('UserMenuContent (design/03-layout-navigation.md §8, D-94 A3)', () => {
    it('di luar onboarding berisi Pengaturan akun dan Keluar', () => {
        renderMenu();

        expect(screen.getByText('Pengaturan akun')).not.toBeNull();
        expect(screen.getByText('Keluar')).not.toBeNull();
        // Pengganti Browser AppShellTest "D-16: menu user ...": label bahasa Indonesia, bukan bawaan kit Inggris (design/03-layout-navigation.md §2.2).
        expect(screen.queryByText('Settings')).toBeNull();
        expect(screen.queryByText('Log out')).toBeNull();
    });

    it('di halaman staff/onboarding/show hanya berisi Keluar', () => {
        mocks.component = 'staff/onboarding/show';
        renderMenu();

        expect(screen.queryByText('Pengaturan akun')).toBeNull();
        expect(screen.getByText('Keluar')).not.toBeNull();
    });
});

// design/03-layout-navigation.md §2.2 + usulan menu Opsi 1b (D-259, D-264): di kerangka pasien ponsel "Akun" sudah ada di bottom nav,
// jadi kerangka itu meminta menu avatar tanpa "Pengaturan akun".
describe('UserMenuContent tanpa Pengaturan akun (kerangka pasien ponsel)', () => {
    it('showSettings=false: hanya nama dan Keluar', () => {
        renderMenu({ showSettings: false });

        expect(screen.getByText('Rina Asisten')).not.toBeNull();
        expect(screen.queryByText('Pengaturan akun')).toBeNull();
        expect(screen.getByText('Keluar')).not.toBeNull();
    });
});
