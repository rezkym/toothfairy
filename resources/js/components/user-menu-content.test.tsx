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

function renderMenu() {
    return render(
        <DropdownMenu open>
            <DropdownMenuContent>
                <UserMenuContent user={user} />
            </DropdownMenuContent>
        </DropdownMenu>,
    );
}

// design/03 §2.2 menu user + §8, D-94 A3: saat onboarding "Pengaturan akun" disembunyikan, "Keluar" tetap.
describe('UserMenuContent (design/03 §8, D-94 A3)', () => {
    it('di luar onboarding berisi Pengaturan akun dan Keluar', () => {
        renderMenu();

        expect(screen.getByText('Pengaturan akun')).not.toBeNull();
        expect(screen.getByText('Keluar')).not.toBeNull();
    });

    it('di halaman staff/onboarding/show hanya berisi Keluar', () => {
        mocks.component = 'staff/onboarding/show';
        renderMenu();

        expect(screen.queryByText('Pengaturan akun')).toBeNull();
        expect(screen.getByText('Keluar')).not.toBeNull();
    });
});
